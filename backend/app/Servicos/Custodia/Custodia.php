<?php

namespace App\Servicos\Custodia;

use App\Exceptions\RegraArquivistica;
use App\Models\Auditoria;
use App\Models\Caixa;
use App\Models\Dossie;
use App\Models\EmprestimoOriginal;
use App\Models\MovimentacaoCaixa;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Endereçamento físico e cadeia de custódia do papel original (seção 13, itens 6 e 7).
 *
 * - ondeEsta(): caixa, endereço (depósito, estante, prateleira, posição), situação e, se estiver fora,
 *   com quem está e até quando. A caixa vem do dossiê ou, se não houver, do lote que digitalizou o volume.
 * - retirar()/devolver(): todo empréstimo vira movimentação da caixa e registro na auditoria. Não se empresta
 *   o que já está fora; a devolução fecha o empréstimo aberto. Nada é apagado: a cadeia é o histórico inteiro.
 */
class Custodia
{
    /** @return array<string, mixed> */
    public function ondeEsta(Dossie $dossie): array
    {
        $caixa = $this->caixaDe($dossie);
        $emprestimo = $this->emprestimoAberto($dossie, $caixa);
        $historico = EmprestimoOriginal::query()
            ->where(fn ($q) => $q->where('dossie_id', $dossie->id)->when($caixa, fn ($q2) => $q2->orWhere('caixa_id', $caixa->id)))
            ->orderByDesc('retirado_em')->limit(20)->get();

        return [
            'dossie' => $dossie->codigo,
            'caixa' => $caixa?->codigo,
            'endereco' => $caixa?->endereco(),
            'situacao' => $emprestimo ? 'emprestado' : ($caixa->situacao ?? 'sem_caixa'),
            'emprestimo' => $emprestimo ? [
                'retirado_por' => $emprestimo->retirado_por,
                'retirado_em' => $emprestimo->retirado_em->toDateTimeString(),
                'devolucao_prevista' => $emprestimo->devolucao_prevista?->toDateString(),
                'atrasado' => $emprestimo->devolucao_prevista !== null && $emprestimo->devolucao_prevista->lt(Carbon::today()),
            ] : null,
            'historico' => $historico->map(fn (EmprestimoOriginal $e) => [
                'retirado_por' => $e->retirado_por, 'retirado_em' => $e->retirado_em->toDateTimeString(),
                'devolvido_em' => $e->devolvido_em?->toDateTimeString(), 'observacao' => $e->observacao,
            ])->all(),
        ];
    }

    public function retirar(Dossie $dossie, User $usuario, string $retiradoPor, ?string $devolucaoPrevista, ?string $observacao = null, ?string $ip = null): EmprestimoOriginal
    {
        $retiradoPor = trim($retiradoPor);
        if (mb_strlen($retiradoPor) < 3) {
            throw new RegraArquivistica('Informe quem está retirando o original.');
        }
        $prevista = $devolucaoPrevista ? Carbon::parse($devolucaoPrevista)->startOfDay() : null;
        if ($prevista && $prevista->lt(Carbon::today())) {
            throw new RegraArquivistica('A devolução prevista não pode ser no passado.');
        }

        return DB::transaction(function () use ($dossie, $usuario, $retiradoPor, $prevista, $observacao, $ip) {
            $caixa = $this->caixaDe($dossie);
            if ($caixa) {
                $caixa = Caixa::query()->lockForUpdate()->findOrFail($caixa->id);
            }
            if ($this->emprestimoAberto($dossie, $caixa)) {
                throw new RegraArquivistica('O original já está emprestado. Registre a devolução antes de um novo empréstimo.');
            }
            if ($caixa && ($caixa->situacao ?? 'no_arquivo') !== 'no_arquivo') {
                throw new RegraArquivistica('A caixa não está no arquivo (situação: '.$caixa->situacao.').');
            }
            $emprestimo = EmprestimoOriginal::query()->create([
                'caixa_id' => $caixa?->id, 'dossie_id' => $dossie->id, 'retirado_por' => $retiradoPor,
                'registrado_por' => $usuario->id, 'retirado_em' => Carbon::now(), 'devolucao_prevista' => $prevista,
                'observacao' => $observacao ? mb_substr(trim($observacao), 0, 255) : null,
            ]);
            if ($caixa) {
                $caixa->update(['situacao' => 'emprestada']);
                MovimentacaoCaixa::query()->create(['caixa_id' => $caixa->id, 'tipo' => 'emprestimo', 'usuario_id' => $usuario->id,
                    'observacao' => mb_substr('Retirada por '.$retiradoPor.' ('.$dossie->codigo.')', 0, 255), 'ocorrido_em' => Carbon::now()]);
            }
            // O nome de quem retirou fica no empréstimo; a trilha guarda só o número do empréstimo.
            Auditoria::registrar($usuario->id, 'original.retirado', 'dossie:'.$dossie->codigo, [
                'caixa' => $caixa?->codigo, 'emprestimo' => $emprestimo->id, 'devolucao_prevista' => $prevista?->toDateString(),
            ], $ip);

            return $emprestimo;
        });
    }

    public function devolver(Dossie $dossie, User $usuario, ?string $observacao = null, ?string $ip = null): EmprestimoOriginal
    {
        return DB::transaction(function () use ($dossie, $usuario, $observacao, $ip) {
            $caixa = $this->caixaDe($dossie);
            $emprestimo = $this->emprestimoAberto($dossie, $caixa, true);
            if (! $emprestimo) {
                throw new RegraArquivistica('Não há empréstimo aberto para este original.');
            }
            $nota = trim(($emprestimo->observacao ?? '').($observacao ? ' | Devolução: '.trim($observacao) : ''), ' |');
            $emprestimo->update(['devolvido_em' => Carbon::now(), 'observacao' => $nota !== '' ? mb_substr($nota, 0, 255) : null]);
            if ($caixa) {
                $caixa->update(['situacao' => 'no_arquivo']);
                MovimentacaoCaixa::query()->create(['caixa_id' => $caixa->id, 'tipo' => 'devolucao', 'usuario_id' => $usuario->id,
                    'observacao' => mb_substr('Devolvida por '.$emprestimo->retirado_por.' ('.$dossie->codigo.')', 0, 255), 'ocorrido_em' => Carbon::now()]);
            }
            Auditoria::registrar($usuario->id, 'original.devolvido', 'dossie:'.$dossie->codigo, ['caixa' => $caixa?->codigo, 'emprestimo' => $emprestimo->id], $ip);

            return $emprestimo;
        });
    }

    public function caixaDe(Dossie $dossie): ?Caixa
    {
        if ($dossie->caixa_id) {
            return Caixa::query()->find($dossie->caixa_id);
        }
        $caixaId = $dossie->volumes()->reorder()->join('lotes', 'lotes.id', '=', 'volumes.lote_id')->whereNotNull('lotes.caixa_id')->value('lotes.caixa_id');

        return $caixaId ? Caixa::query()->find($caixaId) : null;
    }

    private function emprestimoAberto(Dossie $dossie, ?Caixa $caixa, bool $travar = false): ?EmprestimoOriginal
    {
        return EmprestimoOriginal::query()->whereNull('devolvido_em')
            ->when($travar, fn ($q) => $q->lockForUpdate())
            ->where(fn ($q) => $q->where('dossie_id', $dossie->id)->when($caixa, fn ($q2) => $q2->orWhere('caixa_id', $caixa->id)))
            ->latest('retirado_em')->first();
    }
}
