<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Contrato do cliente (Lei 14.133): plano, vigência, cobrança e franquias. Franquia nula usa a do plano.
 * A vigência final considera o último aditivo que prorrogou o prazo.
 */
class Contrato extends Model
{
    public const FORMAS_COBRANCA = ['pagina' => 'Por página certificada', 'mensal' => 'Mensal fixa', 'mista' => 'Mensal com franquia e excedente por página'];

    protected $table = 'contratos';

    protected $guarded = [];

    protected $casts = [
        'inicio' => 'date',
        'fim' => 'date',
        'valor_pagina' => 'float',
        'valor_mensal' => 'float',
    ];

    public function orgao(): BelongsTo
    {
        return $this->belongsTo(Orgao::class);
    }

    public function plano(): BelongsTo
    {
        return $this->belongsTo(Plano::class);
    }

    public function aditivos(): HasMany
    {
        return $this->hasMany(AditivoContrato::class)->orderBy('assinado_em');
    }

    /** Fim da vigência com os aditivos de prazo. */
    public function fimVigente(): Carbon
    {
        $prorrogado = $this->aditivos->whereNotNull('nova_data_fim')->max('nova_data_fim');

        return $prorrogado ? Carbon::parse($prorrogado) : $this->fim->copy();
    }

    public function diasParaVencer(?Carbon $hoje = null): int
    {
        return (int) ($hoje ?? Carbon::today())->copy()->startOfDay()->diffInDays($this->fimVigente()->startOfDay(), false);
    }

    /** Franquia efetiva: a do contrato, senão a do plano. */
    public function franquia(string $campo): int
    {
        return (int) ($this->getAttribute($campo) ?? $this->plano?->getAttribute($campo) ?? 0);
    }
}
