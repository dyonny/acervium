<?php

namespace App\Support;

use App\Models\Orgao;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Endereço próprio do cliente (orgaos.endereco_acesso, ex.: institutojk.acervium.com.br).
 *
 * - No endereço de um cliente só entram usuários daquele órgão. A equipe da plataforma usa o endereço principal.
 * - Usuário de um órgão que tem endereço próprio entra só por ele, não pelo endereço principal.
 * - Órgão sem endereço próprio continua entrando pelo endereço principal, como antes.
 * - Subdomínio do endereço principal que não é de nenhum cliente responde 404.
 *
 * O middleware IdentificaClientePeloEndereco guarda o órgão do endereço na requisição; o login
 * (AuthController) e o próprio middleware usam motivoRecusa() para aplicar a mesma regra.
 */
class ClienteDoEndereco
{
    public const ATRIBUTO = 'acervium.cliente_do_endereco';

    /** Endereço principal do Acervium (ex.: acervium.com.br), sem "www.". */
    public static function dominioPrincipal(): string
    {
        return self::normalizar((string) config('acervium.dominio')) ?? 'localhost';
    }

    public static function ehPrincipal(?string $host): bool
    {
        $host = self::normalizar($host);
        $principal = self::dominioPrincipal();

        return $host === $principal || $host === 'www.'.$principal;
    }

    public static function ehSubdominioDoPrincipal(?string $host): bool
    {
        $host = self::normalizar($host);

        return $host !== null && ! self::ehPrincipal($host) && str_ends_with($host, '.'.self::dominioPrincipal());
    }

    /** Minúsculas, sem esquema, barra, porta nem ponto final. Vazio vira null. */
    public static function normalizar(?string $endereco): ?string
    {
        $e = mb_strtolower(trim((string) $endereco));
        $e = (string) preg_replace('#^[a-z][a-z0-9+.-]*://#', '', $e);
        $e = explode('/', $e)[0];
        $e = (string) preg_replace('/:\d+$/', '', $e);
        $e = rtrim($e, '.');

        return $e === '' ? null : $e;
    }

    /** Órgão do endereço desta requisição (definido pelo middleware), ou null no endereço principal. */
    public static function daRequisicao(Request $request): ?Orgao
    {
        $orgao = $request->attributes->get(self::ATRIBUTO);

        return $orgao instanceof Orgao ? $orgao : null;
    }

    /** Endereço próprio que o usuário é obrigado a usar, ou null (plataforma ou órgão sem endereço). */
    public static function enderecoExigido(User $usuario): ?string
    {
        if (OrgaoAtual::ehPlataforma($usuario) || $usuario->orgao_id === null) {
            return null;
        }
        $endereco = self::normalizar(Orgao::query()->whereKey($usuario->orgao_id)->value('endereco_acesso'));

        return $endereco !== null && ! self::ehPrincipal($endereco) ? $endereco : null;
    }

    /** Mensagem de recusa quando o usuário não pode usar o endereço desta requisição; null quando pode. */
    public static function motivoRecusa(Request $request, User $usuario): ?string
    {
        $doEndereco = self::daRequisicao($request);
        if ($doEndereco !== null) {
            if (OrgaoAtual::ehPlataforma($usuario) || (int) $usuario->orgao_id !== (int) $doEndereco->id) {
                return 'Esta conta não entra por este endereço. Use o endereço do seu órgão.';
            }

            return null;
        }
        $exigido = self::enderecoExigido($usuario);
        if ($exigido !== null && self::normalizar($request->getHost()) !== $exigido) {
            return 'Entre pelo endereço do seu órgão: '.$request->getScheme().'://'.$exigido.'/entrar';
        }

        return null;
    }
}
