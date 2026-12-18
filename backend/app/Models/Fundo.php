<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Fundo extends Model
{
    protected $table = 'fundos';

    protected $guarded = [];

    public function orgao(): BelongsTo
    {
        return $this->belongsTo(Orgao::class);
    }

    public function dossies(): HasMany
    {
        return $this->hasMany(Dossie::class);
    }

    public function series(): HasMany
    {
        return $this->hasMany(Serie::class);
    }
}
