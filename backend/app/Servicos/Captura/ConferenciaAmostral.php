<?php

namespace App\Servicos\Captura;

use App\Exceptions\RegraArquivistica;
use App\Models\Amostragem;
use App\Models\Auditoria;
use App\Models\ConfiguracaoOrgao;
use App\Models\Lote;
use App\Models\Pagina;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Conferência por amostragem estatística em lotes de alta confiança (seção 13, item 3).
 *
 * Plano de aceitação zero (c = 0) calculado pela distribuição hipergeométrica: a amostra é o menor n tal que,
 * se o lote tivesse a taxa de erro tolerada ou mais, a chance de não aparecer NENHUM erro na amostra seria
 * no máximo (1 − confiança). Achou um erro, o lote inteiro volta para a conferência página a página.
 *
 * Só entra lote em que TODAS as páginas com texto têm confiança de OCR no limite do órgão ou acima, e nenhuma
 * foi reprovada no controle de imagem. O sorteio usa uma semente gravada: qualquer auditor refaz a mesma lista.
 */
class ConferenciaAmostral
{
    /**
     * Tamanho da amostra para um lote de N páginas (c = 0, hipergeométrica).
     */
    public static function tamanhoAmostra(int $populacao, float $confianca = 0.95, float $taxaTolerada = 0.02): int
    {
        if ($populacao <= 0) {
            return 0;
        }
        if ($confianca <= 0 || $confianca >= 1 || $taxaTolerada <= 0 || $taxaTolerada >= 1) {
            throw new RegraArquivistica('Confiança e taxa tolerada devem estar entre 0 e 1.');
        }
        $defeitos = max(1, (int) ceil($taxaTolerada * $populacao));
        $alfa = 1 - $confianca;
        // P(0 defeitos em n) = Π_{i=0}^{n-1} (N − D − i) / (N − i)
        $p = 1.0;
        for ($n = 1; $n <= $populacao; $n++) {
            $restantes = $populacao - $defeitos - ($n - 1);
            $p *= max(0, $restantes) / ($populacao - ($n - 1));
            if ($p <= $alfa) {
                return $n;
            }
        }

        return $populacao;
    }

    /** Sorteio reprodutível: ordena os ids pelo HMAC da semente e pega os n primeiros. */
    public static function sortear(array $ids, int $n, string $semente): array
    {
        $ordenados = $ids;
        usort($ordenados, fn ($a, $b) => strcmp(hash_hmac('sha256', (string) $a, $semente), hash_hmac('sha256', (string) $b, $semente)));
        $escolhidos = array_slice($ordenados, 0, $n);
        sort($escolhidos);

        return array_values($escolhidos);
    }

    public function elegivel(Lote $lote): array
    {
        $paginas = $this->paginasDoLote($lote);
        if ($paginas->isEmpty()) {
            return ['elegivel' => false, 'motivo' => 'Lote sem páginas capturadas.'];
        }
        $limite = ConfiguracaoOrgao::paraOrgao($lote->fundo->orgao_id)->limite_confianca;
        if ($paginas->contains(fn ($p) => $p->controle_imagem === 'reprovada')) {
            return ['elegivel' => false, 'motivo' => 'Há página reprovada no controle de imagem.'];
        }
        $baixa = $paginas->filter(fn ($p) => $p->texto_ocr !== null && ($p->confianca_ocr === null || $p->confianca_ocr < $limite))->count();
        if ($baixa > 0) {
            return ['elegivel' => false, 'motivo' => "{$baixa} página(s) com confiança abaixo de ".round($limite * 100).'%: conferência página a página.'];
        }

        return ['elegivel' => true, 'motivo' => null];
    }

    public function sortearAmostra(Lote $lote, User $usuario, float $confianca = 0.95, float $taxaTolerada = 0.02): Amostragem
    {
        $elegivel = $this->elegivel($lote);
        if (! $elegivel['elegivel']) {
            throw new RegraArquivistica('Lote não pode ser conferido por amostragem: '.$elegivel['motivo']);
        }
        if (Amostragem::query()->where('lote_id', $lote->id)->where('resultado', 'pendente')->exists()) {
            throw new RegraArquivistica('Este lote já tem uma amostra sorteada aguardando conferência.');
        }
        $ids = $this->paginasDoLote($lote)->pluck('id')->all();
        $n = self::tamanhoAmostra(count($ids), $confianca, $taxaTolerada);
        $semente = bin2hex(random_bytes(16));
        $amostra = Amostragem::query()->create([
            'lote_id' => $lote->id, 'populacao' => count($ids), 'tamanho_amostra' => $n,
            'confianca' => $confianca, 'taxa_tolerada' => $taxaTolerada, 'semente' => $semente,
            'sorteados' => self::sortear($ids, $n, $semente),
        ]);
        Auditoria::registrar($usuario->id, 'amostragem.sorteada', 'lote:'.$lote->codigo, [
            'populacao' => count($ids), 'amostra' => $n, 'confianca' => $confianca, 'taxa_tolerada' => $taxaTolerada, 'semente' => $semente,
        ]);

        return $amostra;
    }

    /** Registra o resultado da conferência da amostra. Qualquer erro manda o lote para conferência integral. */
    public function decidir(Amostragem $amostra, User $usuario, int $erros): Amostragem
    {
        if ($erros < 0) {
            throw new RegraArquivistica('Número de erros inválido.');
        }

        return DB::transaction(function () use ($amostra, $usuario, $erros) {
            $amostra = Amostragem::query()->lockForUpdate()->findOrFail($amostra->id);
            if ($amostra->resultado !== 'pendente') {
                throw new RegraArquivistica('Esta amostra já foi decidida.');
            }
            $amostra->update([
                'erros' => $erros, 'resultado' => $erros === 0 ? 'aceito' : 'conferencia_integral',
                'decidido_por' => $usuario->id, 'decidido_em' => Carbon::now(),
            ]);
            Auditoria::registrar($usuario->id, 'amostragem.decidida', 'lote:'.$amostra->lote->codigo, [
                'erros' => $erros, 'resultado' => $amostra->resultado,
            ]);

            return $amostra;
        });
    }

    private function paginasDoLote(Lote $lote)
    {
        return Pagina::query()->whereIn('volume_id', $lote->volumes()->select('id'))->whereNotNull('ordem_no_pdf')->orderBy('id')
            ->get(['id', 'texto_ocr', 'confianca_ocr', 'controle_imagem']);
    }
}
