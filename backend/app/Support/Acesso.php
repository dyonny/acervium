<?php

namespace App\Support;

use App\Models\Documento;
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
        $consulta->whereIn('nivel_acesso', self::niveisDo($usuario));

        if ($usuario->fundo_id !== null) {
            $consulta->where(function (Builder $q) use ($usuario) {
                $q->where('nivel_acesso', 'publico')
                    ->orWhere('fundo_id', $usuario->fundo_id);
            });
        }

        return $consulta;
    }

    public static function pode(User $usuario, Documento $documento): bool
    {
        if (! in_array($documento->nivel_acesso, self::niveisDo($usuario), true)) {
            return false;
        }

        if ($documento->nivel_acesso === 'publico' || $usuario->fundo_id === null) {
            return true;
        }

        return $documento->fundo_id === $usuario->fundo_id;
    }
}
