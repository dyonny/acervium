<?php

namespace App\Support;

/**
 * Código de 6 dígitos de aplicativo autenticador (TOTP, RFC 6238 sobre HOTP, RFC 4226): HMAC-SHA1, passo de
 * 30 segundos. Segundo fator obrigatório da equipe da plataforma. Sem dependência externa; os vetores da RFC
 * estão no teste (tests/Unit/TotpTest.php).
 */
class Totp
{
    private const ALFABETO = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public const PASSO = 30;

    public static function novoSegredo(): string
    {
        return self::base32(random_bytes(20));
    }

    public static function codigo(string $segredoBase32, ?int $instante = null, int $digitos = 6): string
    {
        $contador = intdiv($instante ?? time(), self::PASSO);

        return self::hotp(self::deBase32($segredoBase32), $contador, $digitos);
    }

    /** Aceita o código do passo atual e de um passo antes ou depois (relógio do celular um pouco fora). */
    public static function confere(string $segredoBase32, string $codigo, ?int $instante = null): bool
    {
        $codigo = preg_replace('/\s+/', '', $codigo) ?? '';
        if (! preg_match('/^\d{6}$/', $codigo)) {
            return false;
        }
        $instante ??= time();
        foreach ([-1, 0, 1] as $desvio) {
            if (hash_equals(self::codigo($segredoBase32, $instante + $desvio * self::PASSO), $codigo)) {
                return true;
            }
        }

        return false;
    }

    /** Endereço que o aplicativo autenticador lê (por QR ou digitando o segredo). */
    public static function uri(string $segredoBase32, string $conta, string $emissor = 'Acervium'): string
    {
        return 'otpauth://totp/'.rawurlencode($emissor.':'.$conta).'?secret='.$segredoBase32.'&issuer='.rawurlencode($emissor).'&digits=6&period='.self::PASSO;
    }

    public static function hotp(string $chave, int $contador, int $digitos = 6): string
    {
        $hash = hash_hmac('sha1', pack('N2', intdiv($contador, 2 ** 32), $contador % (2 ** 32)), $chave, true);
        $deslocamento = ord($hash[19]) & 0x0F;
        $valor = ((ord($hash[$deslocamento]) & 0x7F) << 24) | (ord($hash[$deslocamento + 1]) << 16) | (ord($hash[$deslocamento + 2]) << 8) | ord($hash[$deslocamento + 3]);

        return str_pad((string) ($valor % (10 ** $digitos)), $digitos, '0', STR_PAD_LEFT);
    }

    public static function base32(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $b) {
            $bits .= str_pad(decbin(ord($b)), 8, '0', STR_PAD_LEFT);
        }
        $saida = '';
        foreach (str_split($bits, 5) as $grupo) {
            $saida .= self::ALFABETO[bindec(str_pad($grupo, 5, '0'))];
        }

        return $saida;
    }

    public static function deBase32(string $texto): string
    {
        $texto = strtoupper(preg_replace('/[\s=]/', '', $texto) ?? '');
        $bits = '';
        foreach (str_split($texto) as $c) {
            $pos = strpos(self::ALFABETO, $c);
            if ($pos === false) {
                throw new \InvalidArgumentException('Segredo do autenticador inválido.');
            }
            $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }
        $saida = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $saida .= chr(bindec($byte));
            }
        }

        return $saida;
    }
}
