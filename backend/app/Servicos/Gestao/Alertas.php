<?php

namespace App\Servicos\Gestao;

use App\Models\Alerta;
use App\Models\Auditoria;
use App\Models\Dossie;
use App\Models\EmprestimoOriginal;
use App\Models\PedidoLai;
use Illuminate\Support\Carbon;

/**
 * Alertas de prazo (seção 13, item 11), gerados uma vez por dia (comando acervium:alertas):
 * - guarda: dossiê de classe eliminável cujo prazo da tabela de temporalidade venceu ou vence em 90 dias.
 *   O alerta só AVISA a CPAD; descarte nunca é automático (seção 10, regra 6). Congelado não gera alerta;
 * - LAI: pedido aberto a 5 dias do prazo ou vencido (20 + 10 dias, art. 11);
 * - original emprestado e não devolvido na data prevista.
 * Alerta que deixou de valer (pedido respondido, original devolvido) é marcado como resolvido, não apagado.
 */
class Alertas
{
    public const DIAS_GUARDA = 90;

    public const DIAS_LAI = 5;

    /** @return array<string, int> quantidade de alertas abertos por tipo */
    public function gerar(int $orgaoId, ?Carbon $hoje = null): array
    {
        $hoje = ($hoje ?? Carbon::today())->copy()->startOfDay();
        $vigentes = [];

        Dossie::query()->with('classe')->where('orgao_id', $orgaoId)->where('legal_hold', false)->each(function (Dossie $d) use ($hoje, &$vigentes) {
            $fim = $d->classe?->fimDaGuarda((int) $d->ano);
            if ($fim === null) {
                return;
            }
            if ($fim->lte($hoje)) {
                $vigentes[] = ['guarda_vencida', 'dossie:'.$d->codigo, "Prazo de guarda do {$d->codigo} cumprido em {$fim->format('d/m/Y')}: pode ir à CPAD para avaliação.", $fim];
            } elseif ($fim->lte($hoje->copy()->addDays(self::DIAS_GUARDA))) {
                $vigentes[] = ['guarda_a_vencer', 'dossie:'.$d->codigo, "Prazo de guarda do {$d->codigo} vence em {$fim->format('d/m/Y')}.", $fim];
            }
        });

        PedidoLai::query()->where('orgao_id', $orgaoId)->where('situacao', 'aberto')->each(function (PedidoLai $p) use ($hoje, &$vigentes) {
            $dias = $p->diasRestantes($hoje);
            if ($dias < 0) {
                $vigentes[] = ['lai_vencido', 'lai:'.$p->protocolo, "Pedido LAI {$p->protocolo} vencido há ".abs($dias).' dia(s).', $p->prazo_em];
            } elseif ($dias <= self::DIAS_LAI) {
                $vigentes[] = ['lai_a_vencer', 'lai:'.$p->protocolo, "Pedido LAI {$p->protocolo} vence em {$dias} dia(s)".($p->prorrogado ? ' (já prorrogado)' : '').'.', $p->prazo_em];
            }
        });

        EmprestimoOriginal::query()->with(['caixa', 'dossie'])->whereNull('devolvido_em')->whereNotNull('devolucao_prevista')
            ->whereDate('devolucao_prevista', '<', $hoje)
            ->where(fn ($q) => $q->whereHas('caixa', fn ($c) => $c->where('orgao_id', $orgaoId))->orWhereHas('dossie', fn ($c) => $c->where('orgao_id', $orgaoId)))
            ->each(function (EmprestimoOriginal $e) use (&$vigentes) {
                $alvo = $e->dossie?->codigo ?? $e->caixa?->codigo;
                $vigentes[] = ['emprestimo_atrasado', 'emprestimo:'.$e->id, "Original de {$alvo} com {$e->retirado_por}, devolução prevista em {$e->devolucao_prevista->format('d/m/Y')}.", $e->devolucao_prevista];
            });

        $chaves = [];
        foreach ($vigentes as [$tipo, $ref, $msg, $vence]) {
            Alerta::query()->updateOrCreate(['orgao_id' => $orgaoId, 'tipo' => $tipo, 'referencia' => $ref],
                ['mensagem' => mb_substr($msg, 0, 255), 'vence_em' => $vence?->toDateString(), 'resolvido_em' => null]);
            $chaves[] = $tipo.'|'.$ref;
        }
        Alerta::query()->where('orgao_id', $orgaoId)->whereNull('resolvido_em')->get()
            ->reject(fn (Alerta $a) => in_array($a->tipo.'|'.$a->referencia, $chaves, true))
            ->each(fn (Alerta $a) => $a->update(['resolvido_em' => Carbon::now()]));

        $porTipo = array_fill_keys(array_keys(Alerta::TIPOS), 0);
        foreach ($vigentes as [$tipo]) {
            $porTipo[$tipo]++;
        }
        Auditoria::registrar(null, 'alertas.gerados', 'orgao:'.$orgaoId, $porTipo, orgaoId: $orgaoId);

        return $porTipo;
    }
}
