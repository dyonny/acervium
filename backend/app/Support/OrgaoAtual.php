<?php

namespace App\Support;

use App\Models\User;

/**
 * Órgão (cliente) do usuário: regra única do multi-órgão. Cada cliente só enxerga o que é dele.
 *
 * - Usuário de cliente: sempre tem orgao_id; sem órgão, não entra em nada (403). Não há mais "primeiro órgão"
 *   como padrão.
 * - Perfil da plataforma (equipe que opera o Acervium): não pertence a nenhum órgão e não usa as telas dos
 *   clientes; usa só o painel /plataforma, que não mostra conteúdo de documento.
 */
class OrgaoAtual
{
    public const PERFIL_PLATAFORMA = 'plataforma';

    public static function ehPlataforma(?User $usuario): bool
    {
        return $usuario !== null && $usuario->perfil === self::PERFIL_PLATAFORMA;
    }

    /** Órgão do usuário de cliente, ou 403 (plataforma, sem órgão ou inativo). */
    public static function exigir(?User $usuario): int
    {
        abort_if($usuario === null || ! $usuario->ativo || self::ehPlataforma($usuario) || $usuario->orgao_id === null, 403, 'Usuário sem órgão vinculado.');

        return (int) $usuario->orgao_id;
    }
}
