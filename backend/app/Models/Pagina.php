<?php

namespace App\Models;

use App\Exceptions\RegraArquivistica;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Página do volume (especificação, seção 4; seção 10, regras 1 e 4). A numeração segue o papel:
 * numero_folha + lado. Verso em branco é registrado sem imagem (ordem_no_pdf nulo) e não pula numeração.
 * Páginas de volume certificado não mudam.
 */
class Pagina extends Model
{
    public const PERFIS = ['txt-pb', 'txt-pb-il', 'txt-cor', 'man-pb', 'man-cor', 'foto', 'planta'];

    protected $table = 'paginas';

    protected $guarded = [];

    protected $casts = [
        'verso_em_branco' => 'boolean',
        'confianca_ocr' => 'float',
        'numero_folha' => 'integer',
        'ordem_no_pdf' => 'integer',
        'dpi' => 'integer',
        'inclinacao_graus' => 'float',
        'controle_motivos' => 'array',
    ];

    protected static function booted(): void
    {
        $bloqueia = function (self $pagina) {
            if (Volume::query()->whereKey($pagina->volume_id)->value('status') === 'certificado') {
                throw new RegraArquivistica('Página de volume certificado não pode ser alterada.');
            }
        };
        static::updating($bloqueia);
        static::deleting($bloqueia);
    }

    public function volume(): BelongsTo
    {
        return $this->belongsTo(Volume::class);
    }

    public function rotuloFolha(): string
    {
        return 'fl. '.$this->numero_folha.($this->lado === 'verso' ? ' v.' : '');
    }
}
