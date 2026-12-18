<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Arquivo na fila de captura, antes de virar volume (ver App\Servicos\Captura\FilaCaptura). */
class Captura extends Model
{
    public const STATUS = [
        'na_fila' => 'Aguardando OCR',
        'ocr_falhou' => 'OCR falhou',
        'para_conferir' => 'Para conferir',
        'conferido' => 'Conferido',
        'descartado' => 'Descartado',
    ];

    protected $table = 'capturas';

    protected $guarded = [];

    protected $casts = [
        'sugestoes' => 'array',
        'ocr_em' => 'datetime',
        'conferido_em' => 'datetime',
        'bytes' => 'integer',
        'paginas' => 'integer',
        'ano' => 'integer',
    ];

    public function orgao(): BelongsTo
    {
        return $this->belongsTo(Orgao::class);
    }

    public function enviadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'enviado_por');
    }

    public function fundo(): BelongsTo
    {
        return $this->belongsTo(Fundo::class);
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    public function volume(): BelongsTo
    {
        return $this->belongsTo(Volume::class);
    }

    /** Identificador do pedido de OCR (o worker devolve o mesmo valor no resultado). */
    public function idOcr(): string
    {
        return 'captura-'.$this->id;
    }

    /** @return list<array{ordem: int, texto: string, confianca: float|null}> */
    public function paginasTexto(): array
    {
        $lista = json_decode((string) $this->texto_paginas, true);

        return is_array($lista) ? $lista : [];
    }

    /** Valor sugerido para um campo, ou null. */
    public function sugestao(string $campo): mixed
    {
        return $this->sugestoes[$campo]['valor'] ?? null;
    }
}
