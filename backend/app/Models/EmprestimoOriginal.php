<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Empréstimo do papel original, com quem retirou, quando e a devolução (cadeia de custódia). */
class EmprestimoOriginal extends Model
{
    protected $table = 'emprestimos_originais';

    protected $guarded = [];

    protected $casts = [
        'retirado_em' => 'datetime',
        'devolucao_prevista' => 'date',
        'devolvido_em' => 'datetime',
    ];

    public function caixa(): BelongsTo
    {
        return $this->belongsTo(Caixa::class);
    }

    public function dossie(): BelongsTo
    {
        return $this->belongsTo(Dossie::class);
    }
}
