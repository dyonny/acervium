<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Contato do cliente por papel: gestor e fiscal do contrato, encarregado de dados (LGPD), técnico e CPAD. */
class ContatoCliente extends Model
{
    public const PAPEIS = [
        'gestor_contrato' => 'Gestor do contrato',
        'fiscal_contrato' => 'Fiscal do contrato',
        'encarregado_dados' => 'Encarregado de dados (LGPD)',
        'responsavel_tecnico' => 'Responsável técnico',
        'presidente_cpad' => 'Presidente da CPAD',
    ];

    protected $table = 'contatos_cliente';

    protected $guarded = [];
}
