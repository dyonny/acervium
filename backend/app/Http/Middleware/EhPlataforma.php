<?php

namespace App\Http\Middleware;

use App\Support\OrgaoAtual;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Painel da plataforma: só a equipe que opera o Acervium (perfil "plataforma"), ativa e que confirmou o segundo
 * fator nesta sessão. Usuário de cliente recebe 403, mesmo sendo admin do órgão dele.
 */
class EhPlataforma
{
    public const SESSAO_SEGUNDO_FATOR = 'plataforma.segundo_fator';

    public function handle(Request $request, Closure $next): Response
    {
        $u = $request->user();
        abort_unless($u && $u->ativo && OrgaoAtual::ehPlataforma($u), 403);
        if (! $request->session()->get(self::SESSAO_SEGUNDO_FATOR)) {
            return redirect()->route('entrar')->withErrors(['email' => 'Entre de novo e confirme o código do autenticador.']);
        }

        return $next($request);
    }
}
