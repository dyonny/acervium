<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Alerta de prazo (seção 13, item 11): guarda, pedido LAI e empréstimo do original. Um por referência. */
class Alerta extends Model
{
    public const TIPOS = [
        'guarda_vencida' => 'Prazo de guarda cumprido',
        'guarda_a_vencer' => 'Prazo de guarda a vencer',
        'lai_a_vencer' => 'Pedido LAI a vencer',
        'lai_vencido' => 'Pedido LAI vencido',
        'emprestimo_atrasado' => 'Original não devolvido',
    ];

    protected $table = 'alertas';

    protected $guarded = [];

    protected $casts = [
        'vence_em' => 'date',
        'resolvido_em' => 'datetime',
    ];
}
