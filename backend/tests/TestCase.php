<?php

namespace Tests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** actingAs() marca o segundo fator como confirmado (os testes do próprio segundo fator desligam). */
    protected bool $simularSegundoFatorConfirmado = true;
    /** Resposta simulada do Have I Been Pwned (corpo e status). Padrão: nenhuma senha vazada. */
    protected string $senhasVazadasCorpo = '';

    protected int $senhasVazadasStatus = 200;

    /** Nenhum teste fala com a internet: a consulta de senhas vazadas usa a resposta simulada acima. */
    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Facades\Http::fake([
            'api.pwnedpasswords.com/*' => fn () => \Illuminate\Support\Facades\Http::response($this->senhasVazadasCorpo, $this->senhasVazadasStatus),
        ]);
    }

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
        // Como o login completo: o código do autenticador já foi confirmado nesta sessão (ExigeSegundoFator).
        if ($this->simularSegundoFatorConfirmado && $user instanceof \App\Models\User) {
            $this->withSession([\App\Support\SegundoFator::SESSAO => ['id' => $user->id, 'em' => time()]]);
        }

        return $this;
    }
}
