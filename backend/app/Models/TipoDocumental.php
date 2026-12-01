<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tipo documental com classe padrão, campos obrigatórios por tipo (seção 3.5) e perfil de
 * digitalização do Anexo I (seção 9.1), que fica registrado em cada página.
 */
class TipoDocumental extends Model
{
    protected $table = 'tipos_documentais';

    protected $guarded = [];

    protected $casts = [
        'contem_dados_pessoais' => 'boolean',
        'campos_obrigatorios' => 'array',
    ];

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }
}
