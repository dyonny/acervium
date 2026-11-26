<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Orgao extends Model
{
    public const TIPOS = ['prefeitura', 'camara', 'autarquia'];

    public function configuracao(): HasOne
    {
        return $this->hasOne(ConfiguracaoOrgao::class);
    }

    public function dossies(): HasMany
    {
        return $this->hasMany(Dossie::class);
    }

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
