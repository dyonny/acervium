<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Conferência por amostragem de um lote de alta confiança (especificação, seção 13, item 3). */
class Amostragem extends Model
{
    protected $table = 'amostragens';

    protected $guarded = [];

    protected $casts = [
        'sorteados' => 'array',
        'confianca' => 'float',
        'taxa_tolerada' => 'float',
        'decidido_em' => 'datetime',
    ];

    public function lote(): BelongsTo
    {
        return $this->belongsTo(Lote::class);
    }
}
