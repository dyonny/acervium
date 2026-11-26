<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Arquivo que uma estação enviou ao servidor (seção 13, item 12). id_local garante que reenvio não duplica. */
class RecebimentoEstacao extends Model
{
    protected $table = 'recebimentos_estacao';

    protected $guarded = [];

    protected $casts = [
        'capturado_em' => 'datetime',
        'vinculado_em' => 'datetime',
    ];

    public function estacao(): BelongsTo
    {
        return $this->belongsTo(Estacao::class);
    }

    public function volume(): BelongsTo
    {
        return $this->belongsTo(Volume::class);
    }
}
