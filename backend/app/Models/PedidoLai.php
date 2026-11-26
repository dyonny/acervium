<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Pedido de acesso à informação (LAI, art. 11): 20 dias, prorrogáveis por mais 10 com justificativa
 * (seção 9.8). O prazo é contado em dias corridos a partir do recebimento.
 */
class PedidoLai extends Model
{
    public const PRAZO_DIAS = 20;

    public const PRORROGACAO_DIAS = 10;

    public const SITUACOES = ['aberto', 'respondido', 'negado', 'parcial'];

    protected $table = 'pedidos_lai';

    protected $guarded = [];

    protected $casts = [
        'recebido_em' => 'date',
        'prazo_em' => 'date',
        'prorrogado' => 'boolean',
        'respondido_em' => 'datetime',
    ];

    public function orgao(): BelongsTo
    {
        return $this->belongsTo(Orgao::class);
    }

    public function dossie(): BelongsTo
    {
        return $this->belongsTo(Dossie::class);
    }

    public function aberto(): bool
    {
        return $this->situacao === 'aberto';
    }

    /** Dias até o prazo (negativo = vencido). */
    public function diasRestantes(?Carbon $hoje = null): int
    {
        $hoje ??= Carbon::today();

        return (int) $hoje->copy()->startOfDay()->diffInDays($this->prazo_em->copy()->startOfDay(), false);
    }
}
