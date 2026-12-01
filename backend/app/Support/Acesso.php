<?php

namespace App\Support;

use App\Models\Documento;
use App\Models\Dossie;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Regra de acesso a documentos, em um único lugar.
 *
 * - Público: qualquer usuário ativo.
 * - Restrito e sigiloso: o perfil precisa listar o nível, e, se o usuário
 *   tiver secretaria definida, o documento precisa ser dessa secretaria.
 *
 * O mesmo critério aparece em duas formas: como escopo de consulta (para listas,
 * sem filtrar depois) e como checagem de um documento (para abrir um registro).
 * Um teste garante que as duas formas dão o mesmo resultado.
 */
class Acesso
{
    /** Perfis que leem a trilha de auditoria (ver AuditoriaController). */
    private const PERFIS_AUDITORIA = ['gestora', 'auditor', 'admin'];

    public static function podeAuditar(User $usuario): bool
    {
        return $usuario->ativo && in_array($usuario->perfil, self::PERFIS_AUDITORIA, true);
    }

    /** @return list<string> */
    public static function niveisDo(User $usuario): array
    {
        if (! $usuario->ativo) {
            return [];
        }

        return config("acervium.perfis.{$usuario->perfil}.niveis", []);
    }

    /** Escopo de consulta: aplicado antes de paginar, nunca depois. */
    public static function aplicar(Builder $consulta, User $usuario): Builder
    {
        self::doOrgao($consulta, $usuario, '');

        return self::escopo($consulta, $usuario, 'nivel_acesso');
    }

    public static function pode(User $usuario, Documento $documento): bool
    {
        return $usuario->orgao_id !== null && $documento->orgao_id === $usuario->orgao_id
            && self::permite($usuario, $documento->nivel_acesso, $documento->fundo_id);
    }

    /** Multi-órgão: só o que é do órgão do usuário; sem órgão, nada. */
    private static function doOrgao(Builder $consulta, User $usuario, string $prefixo): void
    {
        if ($usuario->orgao_id === null) {
            $consulta->whereRaw('1 = 0');

            return;
        }
        $consulta->where($prefixo.'orgao_id', $usuario->orgao_id);
    }

    /**
     * Mesmo critério para dossiês (processos e documentos avulsos), cujo nível fica na coluna "sigilo".
     * Vale antes de qualquer busca (especificação, seção 10, regra 9): volumes e páginas herdam do dossiê.
     */
    public static function aplicarDossies(Builder $consulta, User $usuario, string $prefixo = ''): Builder
    {
        // Multi-órgão: o usuário só vê dossiês do próprio órgão.
        self::doOrgao($consulta, $usuario, $prefixo);

        return self::escopo($consulta, $usuario, $prefixo.'sigilo', $prefixo.'fundo_id');
    }

    public static function podeDossie(User $usuario, Dossie $dossie): bool
    {
        if ($usuario->orgao_id === null || $dossie->orgao_id !== $usuario->orgao_id) {
            return false;
        }

        return self::permite($usuario, $dossie->sigilo, $dossie->fundo_id);
    }

    private static function escopo(Builder $consulta, User $usuario, string $colunaNivel, string $colunaFundo = 'fundo_id'): Builder
    {
        $consulta->whereIn($colunaNivel, self::niveisDo($usuario));

        if ($usuario->fundo_id !== null) {
            $consulta->where(function (Builder $q) use ($usuario, $colunaNivel, $colunaFundo) {
                $q->where($colunaNivel, 'publico')
                    ->orWhere($colunaFundo, $usuario->fundo_id);
            });
        }

        return $consulta;
    }

    private static function permite(User $usuario, string $nivel, ?int $fundoId): bool
    {
        if (! in_array($nivel, self::niveisDo($usuario), true)) {
            return false;
        }

        if ($nivel === 'publico' || $usuario->fundo_id === null) {
            return true;
        }

        return $fundoId === $usuario->fundo_id;
    }
}
