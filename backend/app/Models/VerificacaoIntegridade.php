<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Verificação de integridade: o hash de cada PDF/A certificado é recalculado e comparado com o gravado. */
class VerificacaoIntegridade extends Model
{
    protected $table = 'verificacoes_integridade';

    protected $guarded = [];

    protected $casts = [
        'iniciada_em' => 'datetime',
        'concluida_em' => 'datetime',
        'detalhes' => 'array',
    ];
}
