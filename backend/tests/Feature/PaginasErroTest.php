<?php

namespace Tests\Feature;

use App\Models\Orgao;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Páginas de erro com a marca do sistema, sem detalhes técnicos, e aviso de sessão expirada.
 * Testa as páginas de erro e a tela de entrada (não existia teste para isso antes).
 */
class PaginasErroTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(string $perfil): User
    {
        $orgao = Orgao::query()->firstOrCreate(['sigla' => 'TST'], ['nome' => 'Teste', 'uf' => 'MA']);

        return User::create([
            'name' => 'Teste '.$perfil, 'email' => "erro-{$perfil}@teste.exemplo.gov.br", 'password' => 'senha-de-teste-123',
            'orgao_id' => $orgao->id, 'perfil' => $perfil, 'fundo_id' => null, 'ativo' => true,
        ]);
    }

    public function test_pagina_inexistente_mostra_erro_404_com_marca(): void
    {
        $resposta = $this->get('/esta-pagina-nao-existe');

        $resposta->assertNotFound();
        $resposta->assertSee('Página não encontrada', false);
        $resposta->assertSee('Acervium', false);
        $resposta->assertDontSee('Stack trace', false);
    }

    public function test_perfil_sem_permissao_recebe_pagina_403(): void
    {
        $resposta = $this->actingAs($this->usuario('consulta'))->get('/usuarios');

        $resposta->assertForbidden();
        $resposta->assertSee('Você não tem acesso a esta área', false);
    }

    public function test_pagina_de_sessao_expirada_renderiza_com_link_de_entrada(): void
    {
        $html = $this->app['view']->make('errors.419')->render();

        $this->assertStringContainsString('Sua sessão expirou', $html);
        $this->assertStringContainsString(route('entrar'), $html);
    }

    public function test_visitante_sem_sessao_vai_para_login_com_aviso(): void
    {
        $this->get('/auditoria')->assertRedirect('/entrar?motivo=sessao'); // "/" mostra o site ao visitante

        $this->get('/entrar?motivo=sessao')
            ->assertOk()
            ->assertSee('Sua sessão expirou', false);
    }

    public function test_login_sem_motivo_nao_mostra_aviso(): void
    {
        $this->get('/entrar')
            ->assertOk()
            ->assertDontSee('Sua sessão expirou', false);
    }
}
