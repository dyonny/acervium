<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Assinatura por toque de um volume: o desenho da assinatura, quem assinou, quando, de onde, o hash do PDF que
 * foi assinado e a versão assinada gerada (PDF do volume mais a folha de assinaturas). Imutável depois de gravada:
 * a única mudança aceita é o cancelamento (uma vez só, com quem cancelou, quando e o motivo). Nunca é apagada.
 */
class AssinaturaVolume extends Model
{
    protected $table = 'assinaturas_volume';

    protected $guarded = [];

    protected $casts = [
        'assinado_em' => 'datetime',
        'cancelada_em' => 'datetime',
    ];

    /** Campos que o cancelamento preenche; qualquer outra mudança é recusada. */
    public const CAMPOS_CANCELAMENTO = ['cancelada_em', 'cancelada_por', 'motivo_cancelamento', 'updated_at'];

    protected static function booted(): void
    {
        static::updating(function (self $assinatura) {
            $cancelando = $assinatura->getOriginal('cancelada_em') === null && $assinatura->cancelada_em !== null
                && array_diff(array_keys($assinatura->getDirty()), self::CAMPOS_CANCELAMENTO) === [];
            if (! $cancelando) {
                throw new LogicException('Assinatura gravada não muda: só pode ser cancelada, uma vez.');
            }
        });
        static::deleting(fn () => throw new LogicException('Assinatura gravada não pode ser apagada.'));
    }

    public function cancelada(): bool
    {
        return $this->cancelada_em !== null;
    }

    public function scopeAtivas(Builder $query): Builder
    {
        return $query->whereNull('cancelada_em');
    }

    public function volume(): BelongsTo
    {
        return $this->belongsTo(Volume::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
