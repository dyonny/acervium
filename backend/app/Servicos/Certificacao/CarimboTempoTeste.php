<?php

namespace App\Servicos\Certificacao;

use Illuminate\Support\Carbon;

/** Carimbo de TESTE: hora do servidor e um token derivado do hash. Não substitui uma ACT credenciada. */
class CarimboTempoTeste implements CarimboTempo
{
    public function carimbar(string $hashSha256): array
    {
        $momento = Carbon::now()->startOfSecond();

        return [
            'momento' => $momento,
            'token' => hash('sha256', $hashSha256.'|'.$momento->toIso8601String()),
            'autoridade' => 'Carimbo de teste do servidor (não é ACT ICP-Brasil)',
        ];
    }
}
