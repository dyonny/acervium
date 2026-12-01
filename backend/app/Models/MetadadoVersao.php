<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Versão de metadados de um volume certificado: append-only, a anterior fica preservada com o motivo. */
class MetadadoVersao extends Model
{
    protected $table = 'metadado_versoes';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'campos' => 'array',
        'criado_em' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Versão de metadados não pode ser alterada.'));
        static::deleting(fn () => throw new LogicException('Versão de metadados não pode ser apagada.'));
    }

    public function volume(): BelongsTo
    {
        return $this->belongsTo(Volume::class);
    }
}
