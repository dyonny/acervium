<?php

namespace App\Http\Middleware;

use App\Support\Modulos;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Função liberada só se o plano do cliente incluir o módulo (ou a plataforma ligou para este cliente).
 * Uso nas rotas: ->middleware('modulo:portal_lai'). Módulo desligado = 403 com explicação; a tela some do menu.
 */
class ExigeModulo
{
    public function handle(Request $request, Closure $next, string $modulo): Response
    {
        $orgaoId = $request->user()?->orgao_id;
        if (! Modulos::ativo($orgaoId, $modulo)) {
            $mensagem = 'O plano contratado não inclui: '.(Modulos::CATALOGO[$modulo] ?? $modulo).'.';

            return $request->expectsJson() ? response()->json(['message' => $mensagem], 403) : abort(403, $mensagem);
        }

        return $next($request);
    }
}
