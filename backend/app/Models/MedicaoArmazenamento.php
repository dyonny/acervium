<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Medição do espaço usado pelo acervo do cliente, feita pelo sistema a partir dos arquivos guardados. */
class MedicaoArmazenamento extends Model
{
    protected $table = 'medicoes_armazenamento';

    protected $guarded = [];

    protected $casts = ['medido_em' => 'datetime', 'bytes' => 'integer', 'arquivos' => 'integer'];
}
