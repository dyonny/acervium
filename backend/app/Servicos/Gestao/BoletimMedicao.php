<?php

namespace App\Servicos\Gestao;

use App\Models\Pagina;
use App\Models\Volume;
use Illuminate\Support\Carbon;

/**
 * Boletim de medição mensal (seção 12; Lei 14.133/2021, medição mensal e fiscalização do contrato).
 * Conta só PÁGINAS CERTIFICADAS no mês (imagens do PDF/A; verso em branco sem imagem não conta), agrupadas
 * por lote, por secretaria e por modo de separação, que é como o contrato costuma precificar.
 * O boletim é reprodutível: a mesma consulta no mesmo mês dá o mesmo número, e cada volume entra com o hash.
 */
class BoletimMedicao
{
    /** @return array<string, mixed> */
    public function gerar(int $orgaoId, int $ano, int $mes): array
    {
        $inicio = Carbon::create($ano, $mes, 1)->startOfDay();
        $fim = $inicio->copy()->endOfMonth();

        $volumes = Volume::query()
            ->with(['dossie:id,codigo,fundo_id,orgao_id', 'dossie.fundo:id,sigla,nome_curto', 'lote:id,codigo,modo_separacao'])
            ->whereHas('dossie', fn ($q) => $q->where('orgao_id', $orgaoId))
            ->where('status', 'certificado')
            ->whereBetween('certificado_em', [$inicio, $fim])
            ->orderBy('certificado_em')->orderBy('id')
            ->get();
        $paginas = Pagina::query()->whereIn('volume_id', $volumes->pluck('id'))->whereNotNull('ordem_no_pdf')
            ->selectRaw('volume_id, count(*) as n')->groupBy('volume_id')->pluck('n', 'volume_id');

        $itens = $volumes->map(fn (Volume $v) => [
            'dossie' => $v->dossie->codigo,
            'volume' => $v->numero_volume,
            'secretaria' => $v->dossie->fundo?->sigla,
            'lote' => $v->lote?->codigo ?? 'Sem lote',
            'modo_separacao' => $v->lote?->modo_separacao ?? 'nao_informado',
            'paginas' => (int) ($paginas[$v->id] ?? 0),
            'certificado_em' => $v->certificado_em?->toDateTimeString(),
            'hash_sha256' => $v->hash_sha256,
        ]);

        $agrupar = fn (string $chave) => $itens->groupBy($chave)
            ->map(fn ($g, $k) => ['chave' => (string) $k, 'volumes' => $g->count(), 'paginas' => $g->sum('paginas')])
            ->sortBy('chave')->values()->all();

        return [
            'orgao_id' => $orgaoId,
            'competencia' => sprintf('%04d-%02d', $ano, $mes),
            'periodo' => ['de' => $inicio->toDateString(), 'ate' => $fim->toDateString()],
            'total' => ['volumes' => $itens->count(), 'paginas' => $itens->sum('paginas')],
            'por_lote' => $agrupar('lote'),
            'por_secretaria' => $agrupar('secretaria'),
            'por_modo_separacao' => $agrupar('modo_separacao'),
            'itens' => $itens->values()->all(),
        ];
    }

    /** CSV (separador ";", padrão das planilhas em português) com uma linha por volume e o total no fim. */
    public function csv(array $boletim): string
    {
        $linhas = [['competencia', 'dossie', 'volume', 'secretaria', 'lote', 'modo_separacao', 'paginas', 'certificado_em', 'hash_sha256']];
        foreach ($boletim['itens'] as $i) {
            $linhas[] = [$boletim['competencia'], $i['dossie'], $i['volume'], $i['secretaria'], $i['lote'], $i['modo_separacao'], $i['paginas'], $i['certificado_em'], $i['hash_sha256']];
        }
        $linhas[] = [$boletim['competencia'], 'TOTAL', $boletim['total']['volumes'], '', '', '', $boletim['total']['paginas'], '', ''];

        $saida = fopen('php://temp', 'r+');
        foreach ($linhas as $l) {
            // Evita injeção de fórmula ao abrir na planilha.
            fputcsv($saida, array_map(fn ($c) => is_string($c) && preg_match('/^[=+\-@]/', $c) ? "'".$c : $c, $l), ';', '"', '');
        }
        rewind($saida);

        return "\u{FEFF}".stream_get_contents($saida);
    }
}
