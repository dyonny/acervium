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
            if (! self::alcanca($usuario, $item)) {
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
                return self::alcanca($usuario, $item);
            }
        }

        return false;
    }

    /** Perfil na lista; "orgao_inteiro" exige usuário sem secretaria; "modulo" exige o módulo no plano do cliente; "config" exige a chave ligada. */
    private static function alcanca(User $usuario, array $item): bool
    {
        return in_array($usuario->perfil, $item['perfis'], true)
            && (! ($item['orgao_inteiro'] ?? false) || $usuario->fundo_id === null)
            // Módulo fora do plano do cliente: o item some (o servidor também bloqueia).
            && (! isset($item['modulo']) || $usuario->orgao_id === null || Modulos::ativo($usuario->orgao_id, $item['modulo']))
            // Item que depende de uma chave de configuração (ex.: protótipo desligado em produção).
            && (! isset($item['config']) || (bool) config($item['config']));
    }

    private static function normalizar(?string $caminho): string
    {
        return trim((string) $caminho, '/');
    }
}
