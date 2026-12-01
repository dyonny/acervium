<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Endereço "/": o visitante sem sessão vê o site público (landing); quem está conectado segue para o Acervo.
 * Vem antes de "auth" na rota, então o visitante não é mais mandado ao login ao abrir a página inicial.
 * O site não consulta o acervo: a busca da landing é de demonstração, com documentos fictícios no próprio JS.
 */
class MostrarSiteAoVisitante
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() === null && $request->isMethod('GET') && ! $request->expectsJson()) {
            return response()->view('site.home');
        }

        return $next($request);
    }
}
