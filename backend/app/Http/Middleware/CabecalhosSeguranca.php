<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeçalhos de segurança em todas as respostas.
 *
 * A aplicação usa CSP estrita: sem script ou estilo inline, sem recurso de terceiros.
 * A página de protótipo (/prototipo) ainda tem JS e CSS inline, então recebe uma
 * política própria e mais frouxa, declarada aqui. Remover essa exceção é meta da
 * migração do protótipo para a aplicação.
 */
class CabecalhosSeguranca
{
    private const CSP_APLICACAO = "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; "
        ."font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; "
        ."form-action 'self'; frame-ancestors 'none'";

    private const CSP_PROTOTIPO = "default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; "
        ."img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; "
        ."form-action 'self'; frame-ancestors 'none'";

    public function handle(Request $request, Closure $next): Response
    {
        $resposta = $next($request);

        // A CSP mais frouxa só vale com o protótipo ligado (em produção ele fica desligado e responde 404).
        $prototipo = config('acervium.prototipo') && str_starts_with($request->path(), 'prototipo');

        $resposta->headers->set('Content-Security-Policy', $prototipo ? self::CSP_PROTOTIPO : self::CSP_APLICACAO);
        $resposta->headers->set('X-Content-Type-Options', 'nosniff');
        $resposta->headers->set('X-Frame-Options', 'DENY');
        $resposta->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        // A câmera só é liberada na página de leitura do QR da caixa (/campo), e só para o próprio site.
        $camera = $request->path() === 'campo' ? 'camera=(self)' : 'camera=()';
        $resposta->headers->set('Permissions-Policy', $camera.', microphone=(), geolocation=(), payment=()');
        $resposta->headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $resposta->headers->set('Cross-Origin-Resource-Policy', 'same-origin');

        if ($request->secure()) {
            $resposta->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        if (! $request->is('api/*') && ! $prototipo) {
            $resposta->headers->set('Cache-Control', 'no-store, private');
        }

        return $resposta;
    }
}
