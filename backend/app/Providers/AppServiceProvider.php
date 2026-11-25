<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     *
     * Login: 5 tentativas por minuto por par (e-mail, IP). Limite por IP sozinho
     * deixaria um atacante trocar de e-mail sem parar; por e-mail sozinho, um
     * atacante bloquearia um servidor legítimo de propósito.
     */
    public function boot(): void
    {
        RateLimiter::for('login', function (Request $request) {
            $chave = mb_strtolower((string) $request->input('email')).'|'.$request->ip();

            return Limit::perMinute(5)->by($chave)->response(function () {
                return back()->withErrors([
                    'email' => 'Muitas tentativas. Aguarde um minuto e tente de novo.',
                ])->withInput(request()->except('password'));
            });
        });
    }
}
