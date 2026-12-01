<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Pacote BagIt gerado para a gestão (seção 12): exportação a qualquer momento ou devolução do acervo
 * ao fim do contrato. O hash do manifesto comprova o que foi entregue; o registro não muda.
 */
class PacoteExportacao extends Model
{
    protected $table = 'pacotes_exportacao';

    protected $guarded = [];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Registro de pacote exportado não muda.'));
        static::deleting(fn () => throw new LogicException('Registro de pacote exportado não pode ser apagado.'));
    }
}
