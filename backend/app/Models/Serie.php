<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Serie extends Model
{
    protected $table = 'series';

    protected $guarded = [];

    public function fundo(): BelongsTo
    {
        return $this->belongsTo(Fundo::class);
    }

    public function tipo(): BelongsTo
    {
        return $this->belongsTo(TipoDocumental::class, 'tipo_documental_id');
    }

    public function caixas(): HasMany
    {
        return $this->hasMany(Caixa::class);
    }
}
