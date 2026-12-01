<?php

namespace App\Busca;

use App\Models\User;

/**
 * Busca no texto de cada página (especificação, seção 11). O resultado é uma FOLHA:
 * "Processo 0123/2014, volume 1, fl. 37". A permissão entra antes da consulta, nunca depois.
 * Implementações: BuscaFolhasBanco (agora) e OpenSearch atrás desta mesma interface (decisão D5).
 */
interface BuscaFolhas
{
    /**
     * @param  array{secretaria?: int|null, ano?: int|null}  $filtros
     * @return array{total: int, termos: list<string>, folhas: list<array<string, mixed>>}
     */
    public function buscar(User $usuario, string $consulta, array $filtros = [], int $limite = 50): array;
}
