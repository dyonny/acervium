<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Histórico de congelamento (legal hold) de um dossiê (seção 13, item 8). O registro não é apagado:
 * liberar grava quem liberou, quando e por quê no mesmo registro.
 */
class Congelamento extends Model
{
    protected $table = 'congelamentos';

    protected $guarded = [];

    protected $casts = [
        'aplicado_em' => 'datetime',
        'liberado_em' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Histórico de congelamento não pode ser apagado.'));
    }

    public function dossie(): BelongsTo
    {
        return $this->belongsTo(Dossie::class);
    }

    public function ativo(): bool
    {
        return $this->liberado_em === null;
    }
}
