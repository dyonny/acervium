<?php

namespace App\Http\Middleware;

use App\Models\Auditoria;
use App\Support\AcessoSuporte;
use App\Support\OrgaoAtual;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Telas e API dos clientes: o usuário precisa pertencer a um órgão. A equipe da plataforma é levada ao painel
 * dela (/plataforma); usuário de cliente sem órgão recebe 403. O órgão vira o contexto da auditoria.
 */
class ExigeOrgao
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();
        if (OrgaoAtual::ehPlataforma($usuario)) {
            // Acesso de suporte aberto pela lista de clientes: entra no sistema do cliente como administrador dele.
            $orgaoSuporte = AcessoSuporte::orgaoDaSessao($request, $usuario);
            if ($orgaoSuporte === null) {
                return $request->expectsJson()
                    ? response()->json(['message' => 'A equipe da plataforma não acessa as telas dos clientes.'], 403)
                    : redirect('/plataforma');
            }
            // A segurança da conta (autenticador, códigos) é da conta da equipe: não se mexe por aqui.
            abort_if($request->routeIs('conta.*'), 403, 'No acesso ao sistema do cliente, a segurança da conta fica no painel da plataforma.');
            AcessoSuporte::vestir($usuario, $orgaoSuporte);
            $request->attributes->set(AcessoSuporte::ATRIBUTO, $orgaoSuporte);
        }
        $request->attributes->set(Auditoria::ATRIBUTO_ORGAO, OrgaoAtual::exigir($usuario));
        try {
            return $next($request);
        } finally {
            // O órgão vale só durante esta requisição.
            $request->attributes->remove(Auditoria::ATRIBUTO_ORGAO);
            $request->attributes->remove(AcessoSuporte::ATRIBUTO);
        }
    }
}
