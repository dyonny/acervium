<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Estação de escaneamento (seção 13, item 12). Funciona sem internet e envia o que capturou quando a
 * rede volta. Cada estação tem um segredo HMAC próprio, guardado cifrado com a APP_KEY.
 */
class Estacao extends Model
{
    protected $table = 'estacoes';

    protected $guarded = [];

    protected $hidden = ['chave'];

    protected $casts = [
        'chave' => 'encrypted',
        'ativa' => 'boolean',
        'ultimo_contato_em' => 'datetime',
    ];

    public function orgao(): BelongsTo
    {
        return $this->belongsTo(Orgao::class);
    }

    public function recebimentos(): HasMany
    {
        return $this->hasMany(RecebimentoEstacao::class);
    }
}
