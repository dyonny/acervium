<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Juntada: documento novo entra como volume novo; nunca altera o volume antigo (D4). */
class Juntada extends Model
{
    protected $table = 'juntadas';

    protected $guarded = [];

    protected $casts = ['data' => 'date'];

    public function dossie(): BelongsTo
    {
        return $this->belongsTo(Dossie::class);
    }

    public function volumeNovo(): BelongsTo
    {
        return $this->belongsTo(Volume::class, 'volume_novo_id');
    }
}
