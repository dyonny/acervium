<?php

namespace App\Servicos\Custodia;

use App\Exceptions\RegraArquivistica;
use App\Models\Auditoria;
use App\Models\Congelamento;
use App\Models\Dossie;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Congelamento por processo, o "legal hold" (seção 13, item 8). Enquanto congelado, o dossiê não entra em
 * listagem de eliminação (Dossie::motivosBloqueioEliminacao) e não gera alerta de prazo de guarda vencido.
 * Aplicar e liberar exigem motivo; o histórico fica em congelamentos e na auditoria.
 */
class LegalHold
{
    public function congelar(Dossie $dossie, User $usuario, string $motivo, ?string $referencia = null, ?string $ip = null): Congelamento
    {
        $motivo = trim($motivo);
        if (mb_strlen($motivo) < 10) {
            throw new RegraArquivistica('Informe o motivo do congelamento com pelo menos 10 caracteres.');
        }

        return DB::transaction(function () use ($dossie, $usuario, $motivo, $referencia, $ip) {
            $dossie = Dossie::query()->lockForUpdate()->findOrFail($dossie->id);
            if ($dossie->legal_hold) {
                throw new RegraArquivistica('Este dossiê já está congelado.');
            }
            $c = Congelamento::query()->create([
                'dossie_id' => $dossie->id, 'motivo' => mb_substr($motivo, 0, 255), 'referencia' => $referencia ? mb_substr(trim($referencia), 0, 120) : null,
                'aplicado_por' => $usuario->id, 'aplicado_em' => Carbon::now(),
            ]);
            $dossie->update(['legal_hold' => true]);
            Auditoria::registrar($usuario->id, 'dossie.congelado', 'dossie:'.$dossie->codigo, ['motivo' => $motivo, 'referencia' => $c->referencia], $ip);

            return $c;
        });
    }

    public function liberar(Dossie $dossie, User $usuario, string $motivo, ?string $ip = null): Congelamento
    {
        $motivo = trim($motivo);
        if (mb_strlen($motivo) < 10) {
            throw new RegraArquivistica('Informe o motivo da liberação com pelo menos 10 caracteres.');
        }

        return DB::transaction(function () use ($dossie, $usuario, $motivo, $ip) {
            $dossie = Dossie::query()->lockForUpdate()->findOrFail($dossie->id);
            $c = Congelamento::query()->where('dossie_id', $dossie->id)->whereNull('liberado_em')->latest('aplicado_em')->first();
            if (! $dossie->legal_hold || ! $c) {
                throw new RegraArquivistica('Este dossiê não está congelado.');
            }
            $c->update(['motivo_liberacao' => mb_substr($motivo, 0, 255), 'liberado_por' => $usuario->id, 'liberado_em' => Carbon::now()]);
            $dossie->update(['legal_hold' => false]);
            Auditoria::registrar($usuario->id, 'dossie.liberado', 'dossie:'.$dossie->codigo, ['motivo' => $motivo], $ip);

            return $c;
        });
    }
}
