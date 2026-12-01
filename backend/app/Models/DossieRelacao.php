<?php

namespace App\Models;

use App\Exceptions\RegraArquivistica;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Relação de um dossiê com um fornecedor, servidor ou imóvel (seção 11 e seção 13, item 9).
 * O identificador é gravado só com letras e dígitos, para "12.345.678/0001-90" e "12345678000190" casarem.
 */
class DossieRelacao extends Model
{
    public const TIPOS = ['fornecedor' => 'Fornecedor', 'servidor' => 'Servidor', 'imovel' => 'Imóvel'];

    protected $table = 'dossie_relacoes';

    protected $guarded = [];

    protected static function booted(): void
    {
        static::saving(function (self $r) {
            if (! array_key_exists($r->tipo, self::TIPOS)) {
                throw new RegraArquivistica('Tipo de relação inválido. Use fornecedor, servidor ou imóvel.');
            }
            $r->identificador = self::normalizar((string) $r->identificador);
            if ($r->identificador === '') {
                throw new RegraArquivistica('Informe o identificador da relação.');
            }
        });
    }

    public static function normalizar(string $identificador): string
    {
        return mb_strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $identificador) ?? '');
    }

    public function dossie(): BelongsTo
    {
        return $this->belongsTo(Dossie::class);
    }
}
