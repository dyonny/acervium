<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Versão tarjada de um volume para a LAI (seção 13, item 10). É um artefato derivado: o volume
 * certificado nunca muda. Só vai ao portal depois que um servidor revisa e publica.
 */
class VersaoTarjada extends Model
{
    protected $table = 'versoes_tarjadas';

    protected $guarded = [];

    protected $casts = [
        'ocorrencias' => 'array',
        'publicada' => 'boolean',
    ];

    public function volume(): BelongsTo
    {
        return $this->belongsTo(Volume::class);
    }

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(PedidoLai::class, 'pedido_lai_id');
    }
}
