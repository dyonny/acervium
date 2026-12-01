<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Caixa extends Model
{
    protected $table = 'caixas';

    protected $guarded = [];

    public function serie(): BelongsTo
    {
        return $this->belongsTo(Serie::class);
    }

    public function orgao(): BelongsTo
    {
        return $this->belongsTo(Orgao::class);
    }

    public function fundo(): BelongsTo
    {
        return $this->belongsTo(Fundo::class);
    }

    public function movimentacoes(): HasMany
    {
        return $this->hasMany(MovimentacaoCaixa::class)->orderByDesc('ocorrido_em')->orderByDesc('id');
    }

    /** Endereço físico legível (seção 13, item 6): depósito, estante, prateleira e posição. */
    public function endereco(): string
    {
        return collect([
            $this->deposito,
            $this->estante ? 'estante '.$this->estante : null,
            $this->prateleira ? 'prateleira '.$this->prateleira : null,
            $this->posicao ? 'posição '.$this->posicao : null,
        ])->filter()->implode(', ');
    }
}
