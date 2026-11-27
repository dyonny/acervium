<?php

namespace App\Servicos\Plataforma;

use App\Models\Estacao;
use App\Models\Orgao;
use App\Models\User;
use App\Servicos\Gestao\BoletimMedicao;
use App\Support\Modulos;
use Illuminate\Support\Carbon;

/**
 * Resumo de cada cliente para o painel da plataforma: situação, plano, vigência, uso das franquias, ocupação do
 * armazenamento, integridade, implantação e alertas. Só números e configuração; nenhum conteúdo de documento.
 */
class PainelPlataforma
{
    public const DIAS_ALERTA_CONTRATO = 90;

    public const PERCENTUAL_ALERTA = 80;

    public const PERCENTUAL_CRITICO = 90;

    public const HORAS_ESTACAO_SEM_CONTATO = 72;

    public function __construct(private Preservacao $preservacao, private BoletimMedicao $boletim)
    {
    }

    /** @return array<string, mixed> */
    public function resumo(Orgao $orgao, ?Carbon $hoje = null): array
    {
        $hoje ??= Carbon::today();
        $contrato = $orgao->contratoVigente();
        $ocupacao = $this->preservacao->ocupacao($orgao);
        $paginasMes = $this->boletim->gerar($orgao->id, (int) $hoje->year, (int) $hoje->month)['total']['paginas'];
        $franquiaPaginas = $contrato?->franquia('franquia_paginas_mes');
        $usuarios = User::query()->where('orgao_id', $orgao->id)->where('ativo', true)->count();
        $etapas = $orgao->etapas()->get();
        $verificacao = $orgao->verificacoes()->first();
        $estacoes = Estacao::query()->where('orgao_id', $orgao->id)->where('ativa', true)->get(['codigo', 'nome', 'ultimo_contato_em']);

        $alertas = [];
        $alerta = function (string $nivel, string $texto) use (&$alertas) {
            $alertas[] = ['nivel' => $nivel, 'texto' => $texto];
        };
        if (! $contrato) {
            $alerta('critico', 'Sem contrato vigente: só o acervo básico fica disponível.');
        } elseif (($dias = $contrato->diasParaVencer($hoje)) <= self::DIAS_ALERTA_CONTRATO) {
            $alerta($dias <= 30 ? 'critico' : 'atencao', 'Contrato '.$contrato->numero.' vence em '.$contrato->fimVigente()->format('d/m/Y').' ('.$dias.' dia(s)).');
        }
        if ($ocupacao['percentual'] !== null && $ocupacao['percentual'] >= self::PERCENTUAL_ALERTA) {
            $alerta($ocupacao['percentual'] >= self::PERCENTUAL_CRITICO ? 'critico' : 'atencao', 'Armazenamento em '.$ocupacao['percentual'].'% do contratado.');
        }
        if ($ocupacao['esgota_em'] && Carbon::parse($ocupacao['esgota_em'])->lte($hoje->copy()->addDays(90))) {
            $alerta('atencao', 'No ritmo atual, o espaço contratado acaba em '.Carbon::parse($ocupacao['esgota_em'])->format('d/m/Y').'.');
        }
        if ($franquiaPaginas && $paginasMes > $franquiaPaginas) {
            $alerta('atencao', 'Franquia de páginas do mês ultrapassada: '.number_format($paginasMes, 0, ',', '.').' de '.number_format($franquiaPaginas, 0, ',', '.').'.');
        }
        if ($contrato && $usuarios > $contrato->franquia('usuarios')) {
            $alerta('atencao', $usuarios.' usuários ativos para '.$contrato->franquia('usuarios').' contratados.');
        }
        if ($verificacao && ($verificacao->falhas > 0)) {
            $alerta('critico', 'Integridade: '.$verificacao->falhas.' arquivo(s) com hash diferente do certificado.');
        }
        if (! $verificacao) {
            $alerta('atencao', 'Nenhuma verificação de integridade feita ainda.');
        }
        foreach ($orgao->locais()->get() as $l) {
            if ($l->situacao !== 'ok') {
                $alerta($l->situacao === 'indisponivel' ? 'critico' : 'atencao', 'Armazenamento '.mb_strtolower(\App\Models\LocalArmazenamento::PAPEIS[$l->papel] ?? $l->papel).': '.mb_strtolower(\App\Models\LocalArmazenamento::SITUACOES[$l->situacao] ?? $l->situacao).'.');
            }
        }
        if (! $orgao->locais()->where('papel', 'replica')->exists() && $orgao->situacao === 'ativo') {
            $alerta('atencao', 'Sem réplica do acervo cadastrada.');
        }
        foreach ($estacoes as $e) {
            if (! $e->ultimo_contato_em || $e->ultimo_contato_em->lt(now()->subHours(self::HORAS_ESTACAO_SEM_CONTATO))) {
                $alerta('atencao', 'Estação '.$e->nome.' sem contato há mais de '.self::HORAS_ESTACAO_SEM_CONTATO.' horas.');
            }
        }
        foreach ($etapas->filter->atrasada() as $e) {
            $alerta('atencao', 'Implantação: "'.$e->nome.'" atrasada (prevista para '.$e->previsto_em->format('d/m/Y').').');
        }
        if ($orgao->eliminar_dados_ate && $orgao->eliminar_dados_ate->lte($hoje->copy()->addDays(15))) {
            $alerta('critico', 'Prazo para eliminar os dados após a devolução: '.$orgao->eliminar_dados_ate->format('d/m/Y').'.');
        }

        return [
            'id' => $orgao->id,
            'sigla' => $orgao->sigla,
            'nome' => $orgao->nome,
            'situacao' => $orgao->situacao,
            'situacao_rotulo' => Orgao::SITUACOES[$orgao->situacao] ?? $orgao->situacao,
            'plano' => $contrato?->plano?->nome,
            'contrato' => $contrato ? ['numero' => $contrato->numero, 'fim' => $contrato->fimVigente()->toDateString(), 'dias' => $contrato->diasParaVencer($hoje)] : null,
            'ocupacao' => $ocupacao,
            'paginas_mes' => $paginasMes,
            'franquia_paginas_mes' => $franquiaPaginas,
            'usuarios' => $usuarios,
            'franquia_usuarios' => $contrato?->franquia('usuarios'),
            'estacoes' => $estacoes->count(),
            'franquia_estacoes' => $contrato?->franquia('estacoes'),
            'implantacao' => ['feitas' => $etapas->whereNotNull('realizado_em')->count(), 'total' => $etapas->count()],
            'integridade' => $verificacao ? ['em' => $verificacao->iniciada_em->toDateTimeString(), 'conferidos' => $verificacao->conferidos, 'falhas' => $verificacao->falhas, 'ausentes' => $verificacao->ausentes] : null,
            'modulos' => Modulos::efetivos($orgao),
            'alertas' => $alertas,
        ];
    }
}
