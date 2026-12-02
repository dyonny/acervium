<?php

namespace App\Http\Middleware;

use App\Support\OrgaoAtual;
use App\Support\SegundoFator;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Telas e API das prefeituras: segundo fator (aplicativo autenticador).
 *
 * - Quem tem autenticador precisa ter passado pelo código nesta sessão; senão a sessão é encerrada e a pessoa entra
 *   de novo (ex.: sessão aberta antes de o segundo fator existir).
 * - Perfil obrigado (admin, gestora) sem autenticador cadastrado só acessa a tela de cadastro até terminar.
 * - Os demais perfis seguem normalmente (o segundo fator é opcional para eles).
 * A equipe da plataforma tem o fluxo próprio (EhPlataforma).
 */
class ExigeSegundoFator
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();
        if ($usuario === null || OrgaoAtual::ehPlataforma($usuario) || SegundoFator::confirmadoNaSessao($request, $usuario)) {
            return $next($request);
        }

        if (SegundoFator::ativo($usuario)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson()
                ? response()->json(['message' => 'Entre de novo e confirme o código do autenticador.'], 401)
                : redirect()->route('entrar')->withErrors(['email' => 'Entre de novo e confirme o código do autenticador.']);
        }

        if (SegundoFator::obrigatorio($usuario) && ! $request->routeIs('conta.seguranca*')) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Cadastre o aplicativo autenticador antes de continuar.'], 403)
                : redirect()->route('conta.seguranca.ativar');
        }

        return $next($request);
    }
}
