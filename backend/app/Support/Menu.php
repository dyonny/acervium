<?php

namespace App\Support;

use App\Models\User;

/**
 * Lista de navegação por perfil. A fonte é config('acervium.menu').
 *
 * Esconder um item não protege a tela: cada rota confere o perfil no servidor.
 * Este helper só decide o que aparece no menu.
 */
class Menu
{
    /**
     * Itens do menu para o usuário, na ordem da configuração.
     *
     * @return list<array{chave: string, rotulo: string, url: string, atual: bool}>
     */
    public static function para(User $usuario, string $caminhoAtual): array
    {
        if (! $usuario->ativo) {
            return [];
        }

        $itens = [];

        foreach (config('acervium.menu', []) as $item) {
            if (! in_array($usuario->perfil, $item['perfis'], true)) {
                continue;
            }

            $url = isset($item['rota']) ? route($item['rota']) : url($item['caminho']);

            $itens[] = [
                'chave' => $item['chave'],
                'rotulo' => $item['rotulo'],
                'url' => $url,
                'atual' => self::normalizar(parse_url($url, PHP_URL_PATH)) === self::normalizar($caminhoAtual),
            ];
        }

        return $itens;
    }

    /** Diz se o usuário tem acesso ao item de menu de chave $chave (e está ativo). */
    public static function permite(User $usuario, string $chave): bool
    {
        if (! $usuario->ativo) {
            return false;
        }

        foreach (config('acervium.menu', []) as $item) {
            if ($item['chave'] === $chave) {
                return in_array($usuario->perfil, $item['perfis'], true);
            }
        }

        return false;
    }

    private static function normalizar(?string $caminho): string
    {
        return trim((string) $caminho, '/');
    }
}
