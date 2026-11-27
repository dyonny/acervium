<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Plano comercial da plataforma: módulos incluídos, franquias e SLA. */
class Plano extends Model
{
    protected $table = 'planos';

    protected $guarded = [];

    protected $casts = [
        'modulos' => 'array',
        'ativo' => 'boolean',
        'sla_disponibilidade' => 'float',
    ];
}
