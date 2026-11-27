<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Etapa da implantação do cliente, com previsão, realização e responsável. */
class EtapaImplantacao extends Model
{
    /** Etapas-padrão criadas para todo cliente novo, na ordem. */
    public const PADRAO = [
        'abertura' => 'Abertura do projeto',
        'levantamento' => 'Levantamento do acervo',
        'classificacao' => 'Plano de classificação e tabela de temporalidade aprovados pela CPAD',
        'configuracao' => 'Configuração do sistema',
        'treinamento' => 'Treinamento das equipes',
        'migracao' => 'Migração do acervo antigo',
        'piloto' => 'Piloto',
        'operacao' => 'Operação',
    ];

    protected $table = 'etapas_implantacao';

    protected $guarded = [];

    protected $casts = [
        'previsto_em' => 'date',
        'realizado_em' => 'date',
    ];

    public function atrasada(): bool
    {
        return $this->realizado_em === null && $this->previsto_em !== null && $this->previsto_em->lt(now()->startOfDay());
    }
}
