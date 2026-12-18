<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Classe do plano de classificação, com a tabela de temporalidade (especificação, seções 3.4 e 4).
 * orgao_id nulo = modelo base (CONARQ, atividades-meio); a CPAD do município ajusta as atividades-fim.
 */
class Classe extends Model
{
    public const DESTINACOES = ['eliminacao', 'guarda_permanente'];

    protected $table = 'classes';

    protected $guarded = [];

    protected $casts = [
        'valor_historico' => 'boolean',
        'prazo_corrente_anos' => 'integer',
        'prazo_intermediario_anos' => 'integer',
    ];

    public function pai(): BelongsTo
    {
        return $this->belongsTo(self::class, 'pai_id');
    }

    public function dossies(): HasMany
    {
        return $this->hasMany(Dossie::class);
    }

    public function filhas(): HasMany
    {
        return $this->hasMany(self::class, 'pai_id');
    }

    public function permanente(): bool
    {
        return $this->destinacao === 'guarda_permanente';
    }

    /** Rótulo usado no metadado "classe" do volume: código e nome. */
    public function rotulo(): string
    {
        return trim($this->codigo.' '.$this->nome);
    }

    /**
     * Fim da guarda de um documento produzido no ano informado (fases corrente + intermediária, contadas a
     * partir do fim do ano). Nulo para guarda permanente: o objeto nunca pode ser eliminado.
     */
    public function fimDaGuarda(int $ano): ?\Illuminate\Support\Carbon
    {
        if ($this->permanente()) {
            return null;
        }

        return \Illuminate\Support\Carbon::create($ano, 12, 31)->addYears(($this->prazo_corrente_anos ?? 0) + ($this->prazo_intermediario_anos ?? 0));
    }

    /** Texto do prazo de guarda para o metadado do volume. */
    public function prazoGuarda(): string
    {
        if ($this->prazo_descricao) {
            return $this->prazo_descricao;
        }
        if ($this->permanente()) {
            return 'Permanente';
        }

        return ($this->prazo_corrente_anos ?? 0).' anos na fase corrente + '.($this->prazo_intermediario_anos ?? 0).' anos na intermediária';
    }
}
