<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Tela de entrada: olho de mostrar a senha (botão escondido até o JS carregar; script servido do próprio site). */
class MostrarSenhaTest extends TestCase
{
    public function test_tela_de_entrada_tem_o_olho_de_mostrar_a_senha(): void
    {
        $this->get('/entrar')->assertOk()
            ->assertSee('data-mostrar-senha="password"', false)
            ->assertSee('aria-label="Mostrar senha"', false)
            ->assertSee('js/mostrar-senha.js', false);

        $this->assertFileExists(public_path('js/mostrar-senha.js'));
    }
}
