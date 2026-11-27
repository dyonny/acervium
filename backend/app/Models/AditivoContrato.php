<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Aditivo do contrato (prorrogação de prazo, acréscimo de franquia etc.). */
class AditivoContrato extends Model
{
    protected $table = 'aditivos_contrato';

    protected $guarded = [];

    protected $casts = [
        'nova_data_fim' => 'date',
        'assinado_em' => 'date',
    ];
}
