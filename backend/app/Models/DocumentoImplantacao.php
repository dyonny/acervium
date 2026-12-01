<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Documento da implantação (portaria da CPAD, termo de referência, tabela de temporalidade, ata de aceite). */
class DocumentoImplantacao extends Model
{
    public const TIPOS = [
        'portaria_cpad' => 'Portaria da CPAD',
        'termo_referencia' => 'Termo de referência',
        'tabela_temporalidade' => 'Tabela de temporalidade aprovada',
        'ata_aceite' => 'Ata de aceite',
        'outro' => 'Outro',
    ];

    protected $table = 'documentos_implantacao';

    protected $guarded = [];

    protected $casts = ['data' => 'date'];
}
