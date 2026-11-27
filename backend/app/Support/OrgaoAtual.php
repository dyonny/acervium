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

    /** Cliente nestas situações não usa o sistema (em encerramento ainda entra, para gerar a devolução). */
    public const SITUACOES_SEM_ACESSO = ['suspenso', 'encerrado'];

    public static function ehPlataforma(?User $usuario): bool
    {
        return $usuario !== null && $usuario->perfil === self::PERFIL_PLATAFORMA;
    }

    /** Órgão do usuário de cliente, ou 403 (plataforma, sem órgão ou inativo). */
    public static function exigir(?User $usuario): int
    {
        abort_if($usuario === null || ! $usuario->ativo || self::ehPlataforma($usuario) || $usuario->orgao_id === null, 403, 'Usuário sem órgão vinculado.');
        $situacao = \App\Models\Orgao::query()->whereKey($usuario->orgao_id)->value('situacao');
        abort_if(in_array($situacao, self::SITUACOES_SEM_ACESSO, true), 403, 'O acesso deste órgão está suspenso ou encerrado. Fale com a equipe do Acervium.');

        return (int) $usuario->orgao_id;
    }
}
