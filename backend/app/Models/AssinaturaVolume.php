<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Assinatura por toque de um volume: o desenho da assinatura, quem assinou, quando, de onde, o hash do PDF que
 * foi assinado e a versão assinada gerada (PDF do volume mais a folha de assinaturas). Imutável depois de gravada.
 */
class AssinaturaVolume extends Model
{
    protected $table = 'assinaturas_volume';

    protected $guarded = [];

    protected $casts = [
        'assinado_em' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Assinatura gravada não muda.'));
        static::deleting(fn () => throw new LogicException('Assinatura gravada não pode ser apagada.'));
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
