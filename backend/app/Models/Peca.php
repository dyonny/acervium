<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Peça: índice dentro do volume (especificação, seção 4). Os metadados do Decreto ficam no volume. */
class Peca extends Model
{
    public const ORIGENS = ['separador', 'ia_confirmada', 'manual'];

    protected $table = 'pecas';

    protected $guarded = [];

    protected $casts = [
        'campos' => 'array',
        'data_documento' => 'date',
    ];

    protected static function booted(): void
    {
        $bloqueia = function (self $peca) {
            if (Volume::query()->whereKey($peca->volume_id)->value('status') === 'certificado') {
                throw new \App\Exceptions\RegraArquivistica('Peça de volume certificado não pode ser alterada.');
            }
        };
        static::updating($bloqueia);
        static::deleting($bloqueia);
    }

    public function volume(): BelongsTo
    {
        return $this->belongsTo(Volume::class);
    }

    public function tipo(): BelongsTo
    {
        return $this->belongsTo(TipoDocumental::class, 'tipo_documental_id');
    }
}
