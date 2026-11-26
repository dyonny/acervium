<?php

namespace App\Models;

use App\Exceptions\RegraArquivistica;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Processo ou documento avulso (especificação, seção 4; D3). Documento avulso = dossiê de natureza
 * documento_avulso com um único volume. O nível de acesso é a coluna "sigilo".
 *
 * Descarte nunca é automático (seção 10, regra 6): apagar um dossiê permanente, de valor histórico ou
 * congelado (legal hold) é recusado aqui, no modelo, além de na tela.
 */
class Dossie extends Model
{
    public const NATUREZAS = ['processo', 'documento_avulso'];

    protected $table = 'dossies';

    protected $guarded = [];

    protected $casts = [
        'contem_dado_pessoal' => 'boolean',
        'contem_dado_saude' => 'boolean',
        'legal_hold' => 'boolean',
        'ano' => 'integer',
    ];

    protected static function booted(): void
    {
        static::deleting(function (self $dossie) {
            $motivos = $dossie->motivosBloqueioEliminacao();
            if ($motivos !== []) {
                throw new RegraArquivistica('Este dossiê não pode ser eliminado: '.implode('; ', $motivos).'.');
            }
        });
    }

    public function orgao(): BelongsTo
    {
        return $this->belongsTo(Orgao::class);
    }

    public function fundo(): BelongsTo
    {
        return $this->belongsTo(Fundo::class);
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    public function volumes(): HasMany
    {
        return $this->hasMany(Volume::class)->orderBy('numero_volume');
    }

    public function juntadas(): HasMany
    {
        return $this->hasMany(Juntada::class);
    }

    /** Caixa onde o papel original está guardado (seção 13, item 6). */
    public function caixa(): BelongsTo
    {
        return $this->belongsTo(Caixa::class);
    }

    public function relacoes(): HasMany
    {
        return $this->hasMany(DossieRelacao::class);
    }

    public function congelamentos(): HasMany
    {
        return $this->hasMany(Congelamento::class)->orderByDesc('aplicado_em');
    }

    /** @return list<string> Motivos que impedem incluir o dossiê numa listagem de eliminação. */
    public function motivosBloqueioEliminacao(): array
    {
        $motivos = [];
        $classe = $this->classe;
        if ($classe?->permanente()) {
            $motivos[] = 'a classe '.$classe->codigo.' é de guarda permanente';
        }
        if ($classe?->valor_historico) {
            $motivos[] = 'a classe tem valor histórico';
        }
        if ($this->legal_hold) {
            $motivos[] = 'o dossiê está congelado (legal hold)';
        }

        return $motivos;
    }
}
