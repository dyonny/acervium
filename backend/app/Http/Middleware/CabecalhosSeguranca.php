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

    /**
     * Estatísticas de visitas (Cloudflare Web Analytics, sem cookies): só nas páginas públicas, só para quem não
     * está conectado e só para quem aceitou no aviso de cookies (cookie acervium_estatisticas=sim). Nessas páginas
     * a CSP aceita o script da Cloudflare e o envio das medições.
     * Login e telas de quem está conectado ficam sem terceiros: nelas vai Cache-Control no-transform, que faz a
     * Cloudflare não mexer no HTML (não injeta o script).
     */
    public const ROTAS_COM_ESTATISTICAS = ['inicio', 'privacidade', 'apresentacao', 'termos-lai', 'transparencia', 'transparencia.mostrar'];

    /** Escolha do aviso de cookies (gravada pelo public/js/cookies.js; fora da criptografia de cookies). */
    public const COOKIE_ESTATISTICAS = 'acervium_estatisticas';

    private const ESTATISTICAS_SCRIPT = 'https://static.cloudflareinsights.com';

    private const ESTATISTICAS_ENVIO = 'https://cloudflareinsights.com';

    public function handle(Request $request, Closure $next): Response
    {
        $resposta = $next($request);

        // A CSP mais frouxa só vale com o protótipo ligado (em produção ele fica desligado e responde 404).
        $prototipo = config('acervium.prototipo') && str_starts_with($request->path(), 'prototipo');

        $estatisticas = ! $prototipo && $request->user() === null
            && in_array($request->route()?->getName(), self::ROTAS_COM_ESTATISTICAS, true)
            && $request->cookie(self::COOKIE_ESTATISTICAS) === 'sim';

        $csp = $prototipo ? self::CSP_PROTOTIPO : self::CSP_APLICACAO;
        if ($estatisticas) {
            $csp = str_replace(
                ["script-src 'self';", "connect-src 'self';"],
                ["script-src 'self' ".self::ESTATISTICAS_SCRIPT.';', "connect-src 'self' ".self::ESTATISTICAS_ENVIO.';'],
                $csp
            );
        }
        // Os PDFs da Conferência e do leitor (original e versão assinada) abrem num quadro da própria página: só eles
        // aceitam quadro, e só do próprio site.
        $quadroProprio = in_array($request->route()?->getName(), ['digitalizacao.pdf', 'leitor.pdf', 'leitor.assinado'], true);
        if ($quadroProprio) {
            $csp = str_replace("frame-ancestors 'none'", "frame-ancestors 'self'", $csp);
        }
        $resposta->headers->set('Content-Security-Policy', $csp);
        $resposta->headers->set('X-Content-Type-Options', 'nosniff');
        $resposta->headers->set('X-Frame-Options', $quadroProprio ? 'SAMEORIGIN' : 'DENY');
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
            $resposta->headers->set('Cache-Control', $estatisticas ? 'no-store, private' : 'no-store, private, no-transform');
        }

        return $resposta;
    }
}
