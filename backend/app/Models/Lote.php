<?php

namespace App\Models;

use App\Exceptions\RegraArquivistica;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Lote: unidade de trabalho (D3). O modo de separação é escolhido na abertura e não muda depois
 * (especificação, seção 5.1). Um volume nunca fica dividido entre dois lotes (volumes.lote_id único por volume).
 */
class Lote extends Model
{
    public const MODOS = ['separadores', 'ia'];

    protected $table = 'lotes';

    protected $guarded = [];

    protected $casts = [
        'aberto_em' => 'datetime',
        'encerrado_em' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $lote) {
            if (! in_array($lote->modo_separacao, self::MODOS, true)) {
                throw new RegraArquivistica('Modo de separação inválido.');
            }
            if ($lote->ano_inicial > $lote->ano_final) {
                throw new RegraArquivistica('O ano final do lote não pode ser anterior ao inicial.');
            }
        });
        static::updating(function (self $lote) {
            if ($lote->isDirty('modo_separacao')) {
                throw new RegraArquivistica('O modo de separação é escolhido na abertura do lote e não pode ser trocado depois.');
            }
        });
    }

    public function caixa(): BelongsTo
    {
        return $this->belongsTo(Caixa::class);
    }

    public function fundo(): BelongsTo
    {
        return $this->belongsTo(Fundo::class);
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    public function operador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'operador_id');
    }

    public function volumes(): HasMany
    {
        return $this->hasMany(Volume::class);
    }
}
