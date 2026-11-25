<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Orgao extends Model
{
    protected $table = 'orgaos';

    protected $guarded = [];

    protected $casts = [
        'demonstracao' => 'boolean',
    ];

    public function fundos(): HasMany
    {
        return $this->hasMany(Fundo::class);
    }
}
