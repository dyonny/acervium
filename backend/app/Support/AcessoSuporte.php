<?php

namespace App\Support;

use App\Http\Middleware\EhPlataforma;
use App\Models\Auditoria;
use App\Models\Orgao;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Acesso da equipe da plataforma ao sistema de um cliente ("Acessar sistema" na lista de clientes).
 *
 * - Só a equipe da plataforma, com o código do autenticador confirmado na sessão (EhPlataforma), abre o acesso.
 * - Durante o acesso, nas telas do cliente, o usuário da equipe age como administrador daquele órgão: o perfil e
 *   o órgão são trocados só na memória da requisição (vestir). O banco continua com perfil "plataforma" e sem
 *   órgão; syncOriginalAttributes impede que um save() grave a troca.
 * - Vale por VALIDADE_SEGUNDOS ou até "Voltar ao painel da plataforma". Início e fim vão para a auditoria do
 *   órgão, e tudo o que for feito no acesso fica na auditoria com o usuário da equipe.
 * - Só no endereço principal: no endereço próprio do cliente a equipe continua recusada (ClienteDoEndereco).
 */
final class AcessoSuporte
{
    public const SESSAO = 'plataforma.acesso_cliente';

    /** Atributo da requisição com o id do órgão, quando a requisição está no acesso de suporte. */
    public const ATRIBUTO = 'acervium.acesso_suporte';

    /** Perfil usado no sistema do cliente durante o acesso. */
    public const PERFIL = 'admin';

    public const VALIDADE_SEGUNDOS = 4 * 3600;

    public static function iniciar(Request $request, User $usuario, Orgao $orgao): void
    {
        $request->session()->put(self::SESSAO, ['usuario' => $usuario->id, 'orgao' => $orgao->id, 'ate' => time() + self::VALIDADE_SEGUNDOS]);
        // O código do autenticador já foi confirmado no login da plataforma: vale também nas telas do cliente.
        SegundoFator::marcarConfirmado($request, $usuario);
        Auditoria::registrar($usuario->id, 'plataforma.acesso_cliente.inicio', null, ['orgao' => $orgao->sigla],
            $request->ip(), $request->userAgent(), $orgao->id);
    }

    public static function encerrar(Request $request, User $usuario): ?int
    {
        $acesso = $request->session()->pull(self::SESSAO);
        $request->session()->forget(SegundoFator::SESSAO);
        if (! is_array($acesso) || ! isset($acesso['orgao'])) {
            return null;
        }
        Auditoria::registrar($usuario->id, 'plataforma.acesso_cliente.fim', null, [],
            $request->ip(), $request->userAgent(), (int) $acesso['orgao']);

        return (int) $acesso['orgao'];
    }

    /** Órgão do acesso aberto nesta sessão, ou null (sem acesso, vencido, ou não é a equipe da plataforma). */
    public static function orgaoDaSessao(Request $request, ?User $usuario): ?int
    {
        if ($usuario === null || ! $usuario->ativo || ! OrgaoAtual::ehPlataforma($usuario)) {
            return null;
        }
        $acesso = $request->session()->get(self::SESSAO);
        $fator = $request->session()->get(EhPlataforma::SESSAO_SEGUNDO_FATOR);
        $valido = is_array($acesso) && ($acesso['usuario'] ?? null) === $usuario->id && ($acesso['ate'] ?? 0) >= time()
            && is_array($fator) && ($fator['id'] ?? null) === $usuario->id && ($fator['em'] ?? 0) >= time() - EhPlataforma::VALIDADE_SEGUNDOS;
        if (! $valido) {
            return null;
        }

        return (int) $acesso['orgao'];
    }

    /** Troca, só nesta requisição, o perfil e o órgão do usuário da equipe. Nada disso vai para o banco. */
    public static function vestir(User $usuario, int $orgaoId): void
    {
        $usuario->forceFill(['perfil' => self::PERFIL, 'orgao_id' => $orgaoId]);
        $usuario->syncOriginalAttributes(['perfil', 'orgao_id']);
    }

    public static function naRequisicao(Request $request): bool
    {
        return $request->attributes->has(self::ATRIBUTO);
    }
}
