<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Conteúdo dos QR de capas e separadores (especificação, seção 6): JSON curto assinado com HMAC-SHA256,
 * no formato acv1.<json em base64url>.<16 hex = 8 primeiros bytes do HMAC>. Mesmo formato do protótipo e do
 * worker Python (worker/ocr/acervium_ocr/qr.py); um teste confere o mesmo vetor nos dois lados.
 */
class QrAssinado
{
    private const PREFIXO = 'acv1';

    /** @param array<string, mixed> $payload */
    public static function assinar(array $payload, string $chave): string
    {
        self::exigirChave($chave);
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return self::PREFIXO.'.'.rtrim(strtr(base64_encode($json), '+/', '-_'), '=').'.'.self::assinatura($json, $chave);
    }

    /** @return array<string, mixed> */
    public static function verificar(string $token, string $chave): array
    {
        self::exigirChave($chave);
        $partes = explode('.', trim($token));
        if (count($partes) !== 3 || $partes[0] !== self::PREFIXO) {
            throw new InvalidArgumentException('Formato de QR desconhecido.');
        }
        $json = base64_decode(strtr($partes[1], '-_', '+/'), true);
        if ($json === false || ! hash_equals(self::assinatura($json, $chave), $partes[2])) {
            throw new InvalidArgumentException('Assinatura do QR inválida.');
        }
        $payload = json_decode($json, true);
        if (! is_array($payload) || ! isset($payload['t'])) {
            throw new InvalidArgumentException('QR sem tipo.');
        }

        return $payload;
    }

    private static function assinatura(string $json, string $chave): string
    {
        return substr(hash_hmac('sha256', $json, $chave), 0, 16);
    }

    private static function exigirChave(string $chave): void
    {
        if (strlen($chave) < 8) {
            throw new InvalidArgumentException('Chave de QR ausente ou curta demais (configure ACERVIUM_QR_CHAVE).');
        }
    }
}
