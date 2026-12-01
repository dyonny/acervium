<?php

namespace Tests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * actingAs() como o login de verdade: além de pôr o usuário na guarda, grava na sessão a marca da senha dele
     * (SessionGuard::login faz o mesmo). Sem isso, o AuthenticateSession expulsaria quem o teste trocou de usuário
     * no meio, porque a sessão ainda teria a marca do usuário anterior.
     */
    public function be(Authenticatable $user, $guard = null)
    {
        parent::be($user, $guard);
        $guarda = $guard ?? config('auth.defaults.guard');
        if ($user->getAuthPassword()) {
            $this->withSession(['password_hash_'.$guarda => $this->app['auth']->guard($guarda)->hashPasswordForCookie($user->getAuthPassword())]);
        }

        return $this;
    }
}
