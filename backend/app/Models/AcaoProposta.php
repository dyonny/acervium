<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Ação sugerida pelo assistente de IA (seção 13, item 14). Fica pendente até um servidor aprovar ou recusar;
 * o assistente nunca executa nada sozinho.
 */
class AcaoProposta extends Model
{
    protected $table = 'acoes_propostas';

    protected $guarded = [];

    protected $casts = [
        'parametros' => 'array',
        'resultado' => 'array',
        'decidida_em' => 'datetime',
    ];
}
