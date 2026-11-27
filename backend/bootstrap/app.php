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
        ]);

        $middleware->redirectGuestsTo('/entrar?motivo=sessao');
        $middleware->alias([
            'orgao' => \App\Http\Middleware\ExigeOrgao::class,
            'plataforma' => \App\Http\Middleware\EhPlataforma::class,
            'modulo' => \App\Http\Middleware\ExigeModulo::class,
        ]);

        // A estação de escaneamento não tem sessão: autentica cada envio pela assinatura HMAC (seção 13, item 12).
        $middleware->validateCsrfTokens(except: ['api/estacao/recebimentos']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
