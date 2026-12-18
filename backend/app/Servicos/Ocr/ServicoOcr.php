<?php

namespace App\Servicos\Ocr;

use App\Exceptions\RegraArquivistica;
use App\Models\Auditoria;
use App\Models\Captura;
use App\Models\Pagina;
use App\Models\Volume;
use App\Servicos\Captura\ExtratorCampos;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Pede o OCR de um volume e registra o texto devolvido pelo worker (seção 7, passo 7; seção 8).
 * O texto vai por página (a busca aponta a folha). O volume registra motor, idioma e data, para a
 * auditoria saber como o texto foi gerado. Volume certificado não recebe OCR novo (D4).
 *
 * Segurança (revisão da Fase 4): pedido e resultado são assinados com HMAC (AssinaturaOcr); só se aceita
 * resultado assinado e de um pedido feito por este servidor; o volume é travado durante a gravação.
 */
class ServicoOcr
{
    private const PENDENTE = 'acervium:ocr:pendente:';

    public function __construct(private FilaOcr $fila)
    {
    }

    /** @return array<string, mixed> O pedido enviado. */
    public function solicitar(Volume $volume): array
    {
        if ($volume->certificado()) {
            throw new RegraArquivistica('Volume certificado não passa por OCR de novo.');
        }
        if (! $volume->caminho_objeto) {
            throw new RegraArquivistica('O volume ainda não tem o PDF capturado.');
        }

        $pedido = $this->assinatura()->assinarPedido([
            'versao' => 1,
            'volume_id' => $volume->id,
            'entrada' => $volume->caminho_objeto,
            'saida' => $this->saidaEsperada($volume->id),
            'idioma' => config('acervium.ocr.idioma', 'por'),
            'total_paginas' => $volume->paginas()->whereNotNull('ordem_no_pdf')->count() ?: null,
        ]);
        Cache::put(self::PENDENTE.$volume->id, true, Carbon::now()->addDays(7));
        $this->fila->enviarPedido($pedido);

        return $pedido;
    }

    /**
     * OCR de um arquivo da fila de captura (Digitalização), antes de existir volume. O pedido usa o
     * identificador "captura-<id>" no lugar do número do volume; o worker devolve o mesmo valor.
     *
     * @return array<string, mixed> O pedido enviado.
     */
    public function solicitarCaptura(Captura $captura): array
    {
        $pedido = $this->assinatura()->assinarPedido([
            'versao' => 1,
            'volume_id' => $captura->idOcr(),
            'entrada' => $captura->caminho,
            'saida' => $this->saidaCaptura($captura->id),
            'idioma' => config('acervium.ocr.idioma', 'por'),
            'total_paginas' => null,
        ]);
        Cache::put(self::PENDENTE.$captura->idOcr(), true, Carbon::now()->addDays(7));
        $this->fila->enviarPedido($pedido);

        return $pedido;
    }

    /**
     * Grava um resultado do worker. Falha do worker não muda as páginas e fica na auditoria.
     *
     * @param  array<string, mixed>  $resultado
     */
    public function registrar(array $resultado): Volume|Captura
    {
        if (! $this->assinatura()->resultadoValido($resultado)) {
            throw new RegraArquivistica('Resultado de OCR sem assinatura válida.');
        }
        if (str_starts_with((string) ($resultado['volume_id'] ?? ''), 'captura-')) {
            return $this->registrarCaptura($resultado);
        }
        $volumeId = (int) ($resultado['volume_id'] ?? 0);
        if (! Cache::has(self::PENDENTE.$volumeId)) {
            throw new RegraArquivistica('Resultado de OCR sem pedido em andamento para este volume.');
        }

        if (! ($resultado['ok'] ?? false)) {
            Cache::forget(self::PENDENTE.$volumeId);
            Auditoria::registrar(null, 'ocr.resultado', 'volume:'.$volumeId, ['ok' => false, 'erro' => mb_substr((string) ($resultado['erro'] ?? 'erro desconhecido'), 0, 300)]);

            return Volume::query()->findOrFail($volumeId);
        }

        $paginas = $resultado['paginas'] ?? null;
        if (! is_array($paginas)) {
            throw new RegraArquivistica('Resultado de OCR sem páginas.');
        }

        $volume = DB::transaction(function () use ($volumeId, $paginas, $resultado) {
            $volume = Volume::query()->lockForUpdate()->findOrFail($volumeId);
            if ($volume->certificado()) {
                throw new RegraArquivistica('Volume certificado não recebe OCR novo.');
            }
            // Volume enviado pelo navegador ou pela estação chega sem páginas: cada página do PDF vira a frente de uma
            // folha, a partir da folha inicial do volume, e a quantidade vira as folhas lidas (confere com as declaradas).
            $folhasCriadas = null;
            if (! Pagina::query()->where('volume_id', $volume->id)->whereNotNull('ordem_no_pdf')->exists()) {
                $agora = now();
                $linhas = [];
                foreach ($paginas as $p) {
                    $ordem = is_array($p) ? (int) ($p['ordem_no_pdf'] ?? 0) : 0;
                    if ($ordem >= 1 && ! isset($linhas[$ordem])) {
                        $linhas[$ordem] = ['volume_id' => $volume->id, 'ordem_no_pdf' => $ordem, 'numero_folha' => $volume->folha_inicial + $ordem - 1,
                            'lado' => 'frente', 'verso_em_branco' => false, 'created_at' => $agora, 'updated_at' => $agora];
                    }
                }
                foreach (array_chunk(array_values($linhas), 500) as $bloco) {
                    Pagina::query()->insert($bloco);
                }
                $folhasCriadas = count($linhas);
            }
            foreach ($paginas as $p) {
                if (! is_array($p)) {
                    continue;
                }
                $ordem = (int) ($p['ordem_no_pdf'] ?? 0);
                $confianca = isset($p['confianca']) && is_numeric($p['confianca']) ? max(0, min(1, (float) $p['confianca'])) : null;
                Pagina::query()->where('volume_id', $volume->id)->where('ordem_no_pdf', $ordem)
                    ->update(['texto_ocr' => mb_substr((string) ($p['texto'] ?? ''), 0, 200000), 'confianca_ocr' => $confianca, 'updated_at' => now()]);
            }
            $volume->update([
                'ocr_motor' => mb_substr((string) ($resultado['motor'] ?? 'desconhecido'), 0, 120),
                'ocr_idioma' => mb_substr((string) ($resultado['idioma'] ?? 'por'), 0, 20),
                'ocr_em' => $this->data($resultado['processado_em'] ?? null),
                'status' => $volume->status === 'capturado' ? 'em_conferencia' : $volume->status,
                // Só aceita como PDF/A o caminho que este servidor pediu; o PDF/A é o que se certifica (D4).
                'caminho_pdfa' => ($resultado['saida'] ?? null) === $this->saidaEsperada($volume->id) ? $resultado['saida'] : $volume->caminho_pdfa,
            ] + ($folhasCriadas !== null ? ['folhas_lidas' => $folhasCriadas] : []));

            return $volume;
        });
        Cache::forget(self::PENDENTE.$volumeId);
        Auditoria::registrar(null, 'ocr.resultado', 'volume:'.$volumeId, ['ok' => true, 'paginas' => count($paginas), 'motor' => $resultado['motor'] ?? null]);

        return $volume->refresh();
    }

    /**
     * Consome todos os resultados disponíveis. Usado pelo comando agendado acervium:ocr-resultados.
     * Só mensagem ilegível vai para a auditoria; fila fora do ar sobe como exceção (não é evento do acervo).
     */
    public function processarResultados(int $limite = 500): int
    {
        $feitos = 0;
        while ($feitos < $limite) {
            try {
                $resultado = $this->fila->proximoResultado();
            } catch (MensagemOcrIlegivel $e) {
                Auditoria::registrar(null, 'ocr.resultado', null, ['ok' => false, 'erro' => 'Mensagem ilegível na fila: '.mb_substr($e->getMessage(), 0, 200)]);
                $feitos++;

                continue;
            }
            if ($resultado === null) {
                break;
            }
            try {
                $this->registrar($resultado);
            } catch (Throwable $e) {
                // Recusado (assinatura, volume certificado, formato): fica registrado e o lote segue.
                $alvo = (string) ($resultado['volume_id'] ?? '');
                Auditoria::registrar(null, 'ocr.resultado', str_starts_with($alvo, 'captura-') ? $alvo : 'volume:'.(int) $alvo, ['ok' => false, 'erro' => 'Resultado recusado: '.mb_substr($e->getMessage(), 0, 200)]);
            }
            $feitos++;
        }

        return $feitos;
    }

    /**
     * Resultado de um arquivo da fila de captura: guarda o texto por página e as sugestões de campos
     * (ExtratorCampos) para a conferência. O volume só nasce quando alguém confere.
     *
     * @param  array<string, mixed>  $resultado
     */
    private function registrarCaptura(array $resultado): Captura
    {
        $id = (string) $resultado['volume_id'];
        if (! Cache::has(self::PENDENTE.$id)) {
            throw new RegraArquivistica('Resultado de OCR sem pedido em andamento para esta captura.');
        }
        $capturaId = (int) substr($id, strlen('captura-'));

        $captura = DB::transaction(function () use ($capturaId, $resultado) {
            $captura = Captura::query()->lockForUpdate()->findOrFail($capturaId);
            if ($captura->status !== 'na_fila') {
                throw new RegraArquivistica('Esta captura já saiu da fila de OCR.');
            }
            if (! ($resultado['ok'] ?? false)) {
                $captura->update(['status' => 'ocr_falhou', 'erro' => mb_substr((string) ($resultado['erro'] ?? 'erro desconhecido'), 0, 500)]);

                return $captura;
            }
            $paginas = [];
            foreach (is_array($resultado['paginas'] ?? null) ? $resultado['paginas'] : [] as $p) {
                $ordem = is_array($p) ? (int) ($p['ordem_no_pdf'] ?? 0) : 0;
                if ($ordem >= 1 && ! isset($paginas[$ordem])) {
                    $confianca = isset($p['confianca']) && is_numeric($p['confianca']) ? max(0, min(1, (float) $p['confianca'])) : null;
                    $paginas[$ordem] = ['ordem' => $ordem, 'texto' => mb_substr((string) ($p['texto'] ?? ''), 0, 200000), 'confianca' => $confianca];
                }
            }
            ksort($paginas);
            $paginas = array_values($paginas);
            if ($paginas === []) {
                $captura->update(['status' => 'ocr_falhou', 'erro' => 'O OCR não devolveu nenhuma página.']);

                return $captura;
            }
            $classes = \App\Models\Classe::query()->where('orgao_id', $captura->orgao_id)->get(['id', 'codigo', 'nome']);
            $sugestoes = (new ExtratorCampos)->extrair(array_column($paginas, 'texto'), $classes);
            if (! empty($resultado['nato_digital'])) {
                // O OCRmyPDF achou texto no PDF: ele nasceu digital (não é cópia de papel), então pode dispensar a certificação.
                $sugestoes['nato_digital'] = ['valor' => true, 'nivel' => 'alto', 'fonte' => 'o PDF já tinha texto'];
            }
            $captura->update([
                'status' => 'para_conferir', 'erro' => null, 'paginas' => count($paginas),
                'texto_paginas' => json_encode($paginas, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                'sugestoes' => $sugestoes,
                'ocr_motor' => mb_substr((string) ($resultado['motor'] ?? 'desconhecido'), 0, 120),
                'ocr_em' => $this->data($resultado['processado_em'] ?? null),
                'caminho_pdfa' => ($resultado['saida'] ?? null) === $this->saidaCaptura($captura->id) ? $resultado['saida'] : null,
            ]);

            return $captura;
        });
        Cache::forget(self::PENDENTE.$id);
        Auditoria::registrar(null, 'ocr.resultado', $id, ['ok' => $captura->status === 'para_conferir', 'paginas' => $captura->paginas, 'erro' => $captura->erro]);

        return $captura;
    }

    private function saidaCaptura(int $capturaId): string
    {
        return rtrim((string) config('acervium.ocr.pasta_saida'), '/\\').'/captura-'.$capturaId.'-pdfa.pdf';
    }

    private function saidaEsperada(int $volumeId): string
    {
        return rtrim((string) config('acervium.ocr.pasta_saida'), '/\\').'/volume-'.$volumeId.'-pdfa.pdf';
    }

    private function assinatura(): AssinaturaOcr
    {
        return new AssinaturaOcr((string) config('acervium.ocr.chave'));
    }

    private function data(mixed $valor): Carbon
    {
        try {
            return is_string($valor) ? Carbon::parse($valor) : Carbon::now();
        } catch (Throwable) {
            return Carbon::now();
        }
    }
}
