<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Saída e retorno da caixa ao arquivo da prefeitura (especificação, seção 7, passos 1 e 11). */
class MovimentacaoCaixa extends Model
{
    public const TIPOS = ['saida_para_digitalizacao', 'retorno_ao_arquivo', 'envio_para_avaliacao', 'emprestimo', 'devolucao'];

    protected $table = 'movimentacoes_caixa';

    protected $guarded = [];

    protected $casts = ['ocorrido_em' => 'datetime'];

    public function caixa(): BelongsTo
    {
        return $this->belongsTo(Caixa::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
