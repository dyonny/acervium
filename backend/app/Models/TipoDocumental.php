<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TipoDocumental extends Model
{
    protected $table = 'tipos_documentais';

    protected $guarded = [];

    protected $casts = [
        'contem_dados_pessoais' => 'boolean',
    ];
}
