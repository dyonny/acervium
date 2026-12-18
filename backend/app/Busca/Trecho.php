<?php

namespace App\Busca;

use Illuminate\Support\Str;

/**
 * Trecho de uma folha em volta do termo buscado, e as palavras que casam com a busca, para destacar.
 * A comparação ignora maiúsculas e acentos, como a busca no banco ("licitacao" acha "licitação").
 */
final class Trecho
{
    /** Termo como a busca compara: minúsculo e sem acento. */
    public static function normalizar(string $texto): string
    {
        return Str::lower(Str::ascii($texto));
    }

    /**
     * Recorta o texto em volta da primeira palavra que casa com algum termo (ou o começo, se nenhuma casar).
     *
     * @param  list<string>  $termos
     */
    public static function recortar(string $texto, array $termos, int $antes = 18, int $depois = 32): string
    {
        $palavras = preg_split('/\s+/u', trim($texto), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($palavras === []) {
            return '';
        }
        $normais = self::normais($termos);
        $alvo = 0;
        foreach ($palavras as $i => $palavra) {
            if (self::casa($palavra, $normais)) {
                $alvo = $i;
                break;
            }
        }
        $inicio = max(0, $alvo - $antes);
        $fim = min(count($palavras), $alvo + $depois);

        return ($inicio > 0 ? '… ' : '').implode(' ', array_slice($palavras, $inicio, $fim - $inicio)).($fim < count($palavras) ? ' …' : '');
    }

    /**
     * Divide o trecho em partes, marcando as palavras que casam com algum termo. A view escapa cada parte.
     *
     * @param  list<string>  $termos
     * @return list<array{0: string, 1: bool}>
     */
    public static function partes(string $trecho, array $termos): array
    {
        $normais = self::normais($termos);
        $partes = [];
        foreach (preg_split('/(\s+)/u', $trecho, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $pedaco) {
            $marcar = trim($pedaco) !== '' && self::casa($pedaco, $normais);
            $ultimo = count($partes) - 1;
            if (! $marcar && $ultimo >= 0 && ! $partes[$ultimo][1]) {
                $partes[$ultimo][0] .= $pedaco;
            } else {
                $partes[] = [$pedaco, $marcar];
            }
        }

        return $partes;
    }

    /**
     * @param  list<string>  $termos
     * @return list<string>
     */
    private static function normais(array $termos): array
    {
        return array_values(array_filter(array_map(fn ($t) => self::normalizar((string) $t), $termos), fn ($t) => $t !== ''));
    }

    /** @param  list<string>  $normais */
    private static function casa(string $palavra, array $normais): bool
    {
        $p = self::normalizar($palavra);
        foreach ($normais as $t) {
            if (str_contains($p, $t)) {
                return true;
            }
        }

        return false;
    }
}
