<?php

namespace App\Support;

/**
 * Armadilha de tempo do formulário de proposta (anti-robô sem terceiros). A página leva um carimbo assinado com a
 * hora em que foi aberta; envio que chega rápido demais (menos de 3 segundos), sem carimbo ou com carimbo forjado
 * é de robô. A assinatura é um HMAC com a APP_KEY: o robô não consegue inventar um carimbo antigo.
 */
final class ArmadilhaTempo
{
    public const CAMPO = 'carregado_em';

    public const MINIMO_SEGUNDOS = 3;

    public static function carimbo(?int $agora = null): string
    {
        $momento = $agora ?? time();

        return $momento.'.'.self::assinatura($momento);
    }

    /** Segundos desde que a página foi aberta, ou null se o carimbo faltar, estiver malformado ou for forjado. */
    public static function segundosDesde(mixed $carimbo): ?int
    {
        if (! is_string($carimbo) || ! preg_match('/^(\d{9,11})\.([0-9a-f]{64})$/', $carimbo, $m)) {
            return null;
        }
        if (! hash_equals(self::assinatura((int) $m[1]), $m[2])) {
            return null;
        }

        return time() - (int) $m[1];
    }

    /** Envio de pessoa: carimbo válido, aberto há pelo menos 3 segundos e não vindo do futuro. */
    public static function pareceHumano(mixed $carimbo): bool
    {
        $segundos = self::segundosDesde($carimbo);

        return $segundos !== null && $segundos >= self::MINIMO_SEGUNDOS;
    }

    private static function assinatura(int $momento): string
    {
        return hash_hmac('sha256', 'proposta|'.$momento, (string) config('app.key'));
    }
}
