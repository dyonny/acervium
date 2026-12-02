<?php

namespace App\Support;

/**
 * Endereço de arquivo estático (CSS, JS) com a versão do conteúdo: /css/site.css?v=1a2b3c4d.
 *
 * O Nginx manda os estáticos com cache de 1 ano e a Cloudflare guarda cópia. Sem a versão no endereço, um deploy
 * que muda o site.css continuava entregando o antigo. Com o hash do conteúdo, o endereço muda só quando o arquivo
 * muda de verdade, e cada deploy fura o cache sozinho. Usado nas views pela diretiva @ativo('css/site.css').
 */
final class Ativo
{
    /** @var array<string, string> hash já calculado nesta requisição */
    private static array $versoes = [];

    public static function url(string $caminho): string
    {
        $caminho = ltrim($caminho, '/');
        if (! array_key_exists($caminho, self::$versoes)) {
            $arquivo = public_path($caminho);
            self::$versoes[$caminho] = is_file($arquivo) ? substr((string) md5_file($arquivo), 0, 10) : '';
        }

        $versao = self::$versoes[$caminho];

        return asset($caminho).($versao !== '' ? '?v='.$versao : '');
    }

    /** Só para testes: esquece os hashes guardados. */
    public static function esquecer(): void
    {
        self::$versoes = [];
    }
}
