<?php

namespace App\Servicos\Gestao;

use App\Models\Lote;
use App\Models\Volume;
use Illuminate\Support\Carbon;

/**
 * Painel de produtividade por operador e por estação (seção 13, item 4). Base: lotes abertos no período,
 * com páginas capturadas e o tempo entre abertura e encerramento; volumes certificados do lote.
 * Mede o processo, não a pessoa: serve para dimensionar equipe e achar gargalo, e só gestora e admin veem.
 */
class Produtividade
{
    /**
     * @return array{periodo: array{de: string, ate: string}, por_operador: list<array<string, mixed>>, por_estacao: list<array<string, mixed>>, total: array<string, mixed>}
     */
    public function painel(int $orgaoId, Carbon $de, Carbon $ate): array
    {
        $lotes = Lote::query()
            ->with('operador:id,name')
            ->whereHas('fundo', fn ($q) => $q->where('orgao_id', $orgaoId))
            ->whereBetween('aberto_em', [$de->copy()->startOfDay(), $ate->copy()->endOfDay()])
            ->get();
        $certificados = Volume::query()->whereIn('lote_id', $lotes->pluck('id'))->where('status', 'certificado')
            ->selectRaw('lote_id, count(*) as n')->groupBy('lote_id')->pluck('n', 'lote_id');

        $linha = function ($grupo, string $rotulo) use ($certificados) {
            $paginas = (int) $grupo->sum('paginas');
            $horas = round($grupo->sum(fn (Lote $l) => $l->aberto_em && $l->encerrado_em ? $l->aberto_em->diffInMinutes($l->encerrado_em) : 0) / 60, 2);

            return [
                'rotulo' => $rotulo,
                'lotes' => $grupo->count(),
                'lotes_encerrados' => $grupo->whereNotNull('encerrado_em')->count(),
                'paginas' => $paginas,
                'horas' => $horas,
                'paginas_por_hora' => $horas > 0 ? round($paginas / $horas, 1) : null,
                'volumes_certificados' => (int) $grupo->sum(fn (Lote $l) => $certificados[$l->id] ?? 0),
            ];
        };

        $porOperador = $lotes->groupBy(fn (Lote $l) => $l->operador?->name ?? 'Sem operador')
            ->map(fn ($g, $nome) => $linha($g, (string) $nome))->sortByDesc('paginas')->values()->all();
        $porEstacao = $lotes->groupBy(fn (Lote $l) => $l->estacao ?? 'Sem estação')
            ->map(fn ($g, $nome) => $linha($g, (string) $nome))->sortByDesc('paginas')->values()->all();

        return [
            'periodo' => ['de' => $de->toDateString(), 'ate' => $ate->toDateString()],
            'por_operador' => $porOperador,
            'por_estacao' => $porEstacao,
            'total' => $linha($lotes, 'Total'),
        ];
    }
}
