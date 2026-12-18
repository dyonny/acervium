<?php

namespace App\Servicos\Painel;

use App\Models\Alerta;
use App\Models\Captura;
use App\Models\Dossie;
use App\Models\Fundo;
use App\Models\Orgao;
use App\Models\Pagina;
use App\Models\PedidoLai;
use App\Models\User;
use App\Models\Volume;
use App\Servicos\Gestao\BoletimMedicao;
use App\Support\Acesso;
use App\Support\Menu;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Painel do arquivo (protótipo, tela "painel"): números reais do acervo para quem abre o sistema.
 * Tudo que fala do acervo conta só o que o perfil pode abrir (Acesso::aplicarDossies); fila da digitalização,
 * LAI, alertas e meta do mês só aparecem para quem tem acesso àquilo. Nenhum número é inventado.
 */
class PainelArquivo
{
    /** Situações de volume que ainda esperam certificação (ou o OCR). */
    private const EM_ANDAMENTO = ['capturado', 'em_conferencia'];

    public function __construct(private BoletimMedicao $boletim)
    {
    }

    /** @return array<string, mixed> */
    public function resumo(User $usuario, int $orgaoId, ?Carbon $hoje = null): array
    {
        $hoje ??= Carbon::today();
        $volumes = fn (): Builder => Volume::query()
            ->whereIn('volumes.dossie_id', Acesso::aplicarDossies(Dossie::query(), $usuario)->select('dossies.id'));

        $total = $volumes()->count();
        $certificados = $volumes()->where('status', 'certificado')->count();

        // Páginas com imagem que entraram nos últimos 7 dias (hoje incluído), na média por dia.
        $paginas7 = Pagina::query()->whereIn('volume_id', $volumes()->select('volumes.id'))
            ->whereNotNull('ordem_no_pdf')->where('created_at', '>=', $hoje->copy()->subDays(6)->startOfDay())->count();

        return [
            'total' => $total,
            'certificados' => $certificados,
            'percentual' => $total > 0 ? (int) round($certificados / $total * 100) : 0,
            'certificados_semana' => $volumes()->where('status', 'certificado')->where('certificado_em', '>=', $hoje->copy()->startOfWeek())->count(),
            'em_andamento' => $volumes()->whereIn('status', self::EM_ANDAMENTO)->count(),
            'paginas_dia' => (int) round($paginas7 / 7),
            'paginas_7_dias' => $paginas7,
            'fila' => Menu::permite($usuario, 'captura') ? $this->fila($orgaoId) : null,
            'lai' => Menu::permite($usuario, 'lai') ? $this->lai($orgaoId, $hoje) : null,
            'por_fundo' => $this->porFundo($volumes(), $orgaoId),
            'alertas' => $this->alertas($usuario, $orgaoId),
            'meta' => Menu::permite($usuario, 'gestao') ? $this->meta($orgaoId, $hoje) : null,
            'evolucao' => $this->evolucao($volumes(), $hoje),
        ];
    }

    /** @return array{para_conferir: int, ocr_falhou: int, lendo: int} */
    private function fila(int $orgaoId): array
    {
        $contagem = Captura::query()->where('orgao_id', $orgaoId)->whereIn('status', ['na_fila', 'ocr_falhou', 'para_conferir'])
            ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return [
            'para_conferir' => (int) ($contagem['para_conferir'] ?? 0),
            'ocr_falhou' => (int) ($contagem['ocr_falhou'] ?? 0),
            'lendo' => (int) ($contagem['na_fila'] ?? 0),
        ];
    }

    /** @return array{abertos: int, dias_mais_antigo: int|null} */
    private function lai(int $orgaoId, Carbon $hoje): array
    {
        $abertos = PedidoLai::query()->where('orgao_id', $orgaoId)->where('situacao', 'aberto');
        $maisAntigo = (clone $abertos)->orderBy('prazo_em')->first();

        return ['abertos' => $abertos->count(), 'dias_mais_antigo' => $maisAntigo?->diasRestantes($hoje)];
    }

    /** @return list<array{nome: string, sigla: string, total: int, certificados: int, percentual: int}> */
    private function porFundo(Builder $volumes, int $orgaoId): array
    {
        $linhas = $volumes->join('dossies', 'dossies.id', '=', 'volumes.dossie_id')
            ->selectRaw("dossies.fundo_id, count(*) as total, sum(case when volumes.status = 'certificado' then 1 else 0 end) as certificados")
            ->groupBy('dossies.fundo_id')->get();
        $fundos = Fundo::query()->where('orgao_id', $orgaoId)->whereIn('id', $linhas->pluck('fundo_id'))->get(['id', 'sigla', 'nome_curto'])->keyBy('id');

        return $linhas->map(function ($l) use ($fundos) {
            $total = (int) $l->total;
            $cert = (int) $l->certificados;

            return [
                'nome' => $fundos[$l->fundo_id]->nome_curto ?? 'Sem secretaria',
                'sigla' => $fundos[$l->fundo_id]->sigla ?? '—',
                'total' => $total,
                'certificados' => $cert,
                'percentual' => $total > 0 ? (int) round($cert / $total * 100) : 0,
            ];
        })->sortByDesc('total')->values()->all();
    }

    /**
     * Alertas de prazo abertos, com a mesma regra da Gestão: gestora e admin do órgão inteiro veem todos;
     * ouvidoria vê os da LAI; comissão vê os de guarda; os demais perfis não veem alertas.
     *
     * @return list<array{rotulo: string, mensagem: string, vence_em: string|null, nivel: string}>
     */
    private function alertas(User $usuario, int $orgaoId): array
    {
        $tipos = match (true) {
            $usuario->perfil === 'ouvidoria' => ['lai_a_vencer', 'lai_vencido'],
            $usuario->perfil === 'comissao' => ['guarda_vencida', 'guarda_a_vencer'],
            Menu::permite($usuario, 'gestao') => array_keys(Alerta::TIPOS),
            default => [],
        };
        if ($tipos === []) {
            return [];
        }

        return Alerta::query()->where('orgao_id', $orgaoId)->whereNull('resolvido_em')->whereIn('tipo', $tipos)
            ->orderByRaw('vence_em is null')->orderBy('vence_em')->limit(6)->get(['tipo', 'mensagem', 'vence_em'])
            ->map(fn (Alerta $a) => [
                'rotulo' => Alerta::TIPOS[$a->tipo] ?? $a->tipo,
                'mensagem' => $a->mensagem,
                'vence_em' => $a->vence_em?->format('d/m/Y'),
                'nivel' => in_array($a->tipo, ['guarda_vencida', 'lai_vencido', 'emprestimo_atrasado'], true) ? 'critico' : 'atencao',
            ])->all();
    }

    /**
     * Páginas certificadas no mês contra a franquia do contrato; nula quando não há franquia cadastrada.
     *
     * @return array{paginas: int, franquia: int, percentual: int}|null
     */
    private function meta(int $orgaoId, Carbon $hoje): ?array
    {
        $franquia = Orgao::query()->find($orgaoId)?->contratoVigente()?->franquia('franquia_paginas_mes');
        if (! $franquia) {
            return null;
        }
        $paginas = (int) $this->boletim->gerar($orgaoId, (int) $hoje->year, (int) $hoje->month)['total']['paginas'];

        return ['paginas' => $paginas, 'franquia' => $franquia, 'percentual' => (int) round($paginas / $franquia * 100)];
    }

    /** @return list<array{mes: string, total: int}> volumes certificados em cada um dos últimos 6 meses */
    private function evolucao(Builder $volumes, Carbon $hoje): array
    {
        $inicio = $hoje->copy()->startOfMonth()->subMonths(5);
        $porMes = $volumes->where('status', 'certificado')->where('certificado_em', '>=', $inicio)->pluck('certificado_em')
            ->countBy(fn ($d) => Carbon::parse($d)->format('Y-m'));
        $nomes = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
        $meses = [];
        for ($m = $inicio->copy(); $m->lte($hoje); $m->addMonth()) {
            $meses[] = ['mes' => $nomes[$m->month - 1].'/'.$m->format('y'), 'total' => (int) ($porMes[$m->format('Y-m')] ?? 0)];
        }

        return $meses;
    }
}
