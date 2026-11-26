<?php

namespace App\Servicos\Ocr;

use App\Exceptions\RegraArquivistica;
use App\Models\Auditoria;
use App\Models\Pagina;
use App\Models\Volume;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Pede o OCR de um volume e registra o texto devolvido pelo worker (seção 7, passo 7; seção 8).
 * O texto vai por página (a busca aponta a folha). O volume registra motor, idioma e data, para a
 * auditoria saber como o texto foi gerado. Volume certificado não recebe OCR novo (D4).
 */
class ServicoOcr
{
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

        $pedido = [
            'versao' => 1,
            'volume_id' => $volume->id,
            'entrada' => $volume->caminho_objeto,
            'saida' => rtrim((string) config('acervium.ocr.pasta_saida'), '/\\').'/volume-'.$volume->id.'-pdfa.pdf',
            'idioma' => config('acervium.ocr.idioma', 'por'),
            'total_paginas' => $volume->paginas()->whereNotNull('ordem_no_pdf')->count() ?: null,
        ];
        $this->fila->enviarPedido($pedido);

        return $pedido;
    }

    /**
     * Grava um resultado do worker. Falha do worker não muda as páginas e fica na auditoria.
     *
     * @param  array<string, mixed>  $resultado
     */
    public function registrar(array $resultado): Volume
    {
        $volume = Volume::query()->findOrFail((int) ($resultado['volume_id'] ?? 0));
        if ($volume->certificado()) {
            throw new RegraArquivistica('Volume certificado não recebe OCR novo.');
        }

        if (! ($resultado['ok'] ?? false)) {
            Auditoria::registrar(null, 'ocr.resultado', 'volume:'.$volume->id, ['ok' => false, 'erro' => mb_substr((string) ($resultado['erro'] ?? 'erro desconhecido'), 0, 300)]);

            return $volume;
        }

        $paginas = $resultado['paginas'] ?? null;
        if (! is_array($paginas)) {
            throw new RegraArquivistica('Resultado de OCR sem páginas.');
        }

        DB::transaction(function () use ($volume, $paginas, $resultado) {
            foreach ($paginas as $p) {
                $ordem = (int) ($p['ordem_no_pdf'] ?? 0);
                $confianca = isset($p['confianca']) && is_numeric($p['confianca']) ? max(0, min(1, (float) $p['confianca'])) : null;
                Pagina::query()->where('volume_id', $volume->id)->where('ordem_no_pdf', $ordem)
                    ->update(['texto_ocr' => mb_substr((string) ($p['texto'] ?? ''), 0, 200000), 'confianca_ocr' => $confianca, 'updated_at' => now()]);
            }
            $volume->update([
                'ocr_motor' => mb_substr((string) ($resultado['motor'] ?? 'desconhecido'), 0, 120),
                'ocr_idioma' => mb_substr((string) ($resultado['idioma'] ?? 'por'), 0, 20),
                'ocr_em' => isset($resultado['processado_em']) ? Carbon::parse($resultado['processado_em']) : now(),
                'status' => $volume->status === 'capturado' ? 'em_conferencia' : $volume->status,
            ]);
        });
        Auditoria::registrar(null, 'ocr.resultado', 'volume:'.$volume->id, ['ok' => true, 'paginas' => count($paginas), 'motor' => $resultado['motor'] ?? null]);

        return $volume->refresh();
    }

    /** Consome todos os resultados disponíveis. Usado pelo comando agendado acervium:ocr-resultados. */
    public function processarResultados(int $limite = 500): int
    {
        $feitos = 0;
        while ($feitos < $limite && ($resultado = $this->fila->proximoResultado()) !== null) {
            try {
                $this->registrar($resultado);
            } catch (RegraArquivistica) {
                // Resultado para volume certificado ou malformado: ignora e segue; fica fora das páginas.
            }
            $feitos++;
        }

        return $feitos;
    }
}
