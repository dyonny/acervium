<?php

namespace App\Http\Middleware;

use App\Models\Auditoria;
use App\Models\Orgao;
use App\Support\ClienteDoEndereco;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Identifica o cliente pelo endereço (orgaos.endereco_acesso) e aplica a regra de ClienteDoEndereco:
 * subdomínio desconhecido responde 404; no endereço do cliente o painel da plataforma não abre e o visitante
 * vai direto ao login; sessão aberta por quem não pode usar este endereço é encerrada.
 */
class IdentificaClientePeloEndereco
{
    public function handle(Request $request, Closure $next): Response
    {
        $host = ClienteDoEndereco::normalizar($request->getHost());
        $orgao = null;
        if (! ClienteDoEndereco::ehPrincipal($host)) {
            $orgao = Orgao::query()->where('endereco_acesso', $host)->first();
            abort_if($orgao === null && ClienteDoEndereco::ehSubdominioDoPrincipal($host), 404);
        }
        $request->attributes->set(ClienteDoEndereco::ATRIBUTO, $orgao);
        View::share('clienteDoEndereco', $orgao);

        if ($orgao !== null && $request->is('plataforma', 'plataforma/*')) {
            abort(404);
        }

        $usuario = $request->user();
        if ($usuario !== null && ($motivo = ClienteDoEndereco::motivoRecusa($request, $usuario))) {
            Auditoria::registrar($usuario->id, 'login.encerrado', null, ['motivo' => 'endereco_de_acesso', 'endereco' => $host], $request->ip(), $request->userAgent());
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson()
                ? response()->json(['message' => $motivo], 403)
                : redirect()->route('entrar')->withErrors(['email' => $motivo]);
        }

        if ($orgao !== null && $usuario === null && $request->isMethod('GET') && $request->path() === '/') {
            return redirect()->route('entrar');
        }

        return $next($request);
    }
}
