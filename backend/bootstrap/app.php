<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            \App\Http\Middleware\CabecalhosSeguranca::class,
            // Trocou a senha (redefinição por e-mail ou outra), as outras sessões abertas caem no pedido seguinte.
            \Illuminate\Session\Middleware\AuthenticateSession::class,
            // Endereço próprio do cliente (ex.: institutojk.acervium.com.br): só os usuários daquele órgão entram por ele.
            \App\Http\Middleware\IdentificaClientePeloEndereco::class,
        ]);

        // Escolha do aviso de cookies: gravada pelo JavaScript (public/js/cookies.js), então não vem criptografada.
        $middleware->encryptCookies(except: [\App\Http\Middleware\CabecalhosSeguranca::COOKIE_ESTATISTICAS]);

        $middleware->redirectGuestsTo('/entrar?motivo=sessao');
        $middleware->alias([
            'orgao' => \App\Http\Middleware\ExigeOrgao::class,
            'site.visitante' => \App\Http\Middleware\MostrarSiteAoVisitante::class,
            'segundo.fator' => \App\Http\Middleware\ExigeSegundoFator::class,
            'plataforma' => \App\Http\Middleware\EhPlataforma::class,
            'modulo' => \App\Http\Middleware\ExigeModulo::class,
        ]);

        // Em "/", o site do visitante precisa rodar antes de "auth" (senão o visitante iria direto ao login).
        $middleware->prependToPriorityList(
            before: \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
            prepend: \App\Http\Middleware\MostrarSiteAoVisitante::class,
        );
        // Os cabeçalhos de segurança (CSP) envolvem o site também: entram antes dele na ordem.
        $middleware->prependToPriorityList(
            before: \App\Http\Middleware\MostrarSiteAoVisitante::class,
            prepend: \App\Http\Middleware\CabecalhosSeguranca::class,
        );
        // O endereço do cliente decide antes do site e do "auth": no endereço do cliente a raiz leva ao login e
        // /plataforma responde 404 (sem isso, "auth" e o site rodariam primeiro). Fica depois da sessão.
        $middleware->prependToPriorityList(
            before: \App\Http\Middleware\MostrarSiteAoVisitante::class,
            prepend: \App\Http\Middleware\IdentificaClientePeloEndereco::class,
        );

        // A estação de escaneamento não tem sessão: autentica cada envio pela assinatura HMAC (seção 13, item 12).
        $middleware->validateCsrfTokens(except: ['api/estacao/recebimentos']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
