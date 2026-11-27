<?php

namespace Tests\Feature;

use App\Models\Orgao;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Confere, no HTML da página inicial, quais itens do menu cada perfil vê. */
class MenuPorPerfilTest extends TestCase
{
    use RefreshDatabase;

    private int $orgaoId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->orgaoId = Orgao::create(['nome' => 'Prefeitura de Teste', 'sigla' => 'TST', 'uf' => 'MA'])->id;
    }

    private function usuario(string $perfil): User
    {
        return User::create([
            'name' => 'Menu '.$perfil, 'email' => "{$perfil}.menu@teste.exemplo.gov.br", 'password' => 'senha-de-teste-123',
            'orgao_id' => $this->orgaoId, 'perfil' => $perfil, 'fundo_id' => null, 'ativo' => true,
        ]);
    }

    /** Trecho do HTML que contém só a navegação principal. */
    private function menuDe(string $html): string
    {
        $this->assertMatchesRegularExpression('/<nav aria-label="Principal" class="navegacao[^"]*">.*?<\/nav>/s', $html);
        preg_match('/<nav aria-label="Principal" class="navegacao[^"]*">.*?<\/nav>/s', $html, $m);

        return $m[0];
    }

    /** Confere a presença ou ausência de cada item pelo link que ele gera. */
    private function assertItens(string $menu, array $presentes, array $ausentes): void
    {
        $links = [
            'acervo' => route('inicio'),
            'auditoria' => route('auditoria'),
            'usuarios' => route('usuarios'),
            'prototipo' => url('/prototipo'),
        ];

        foreach ($presentes as $chave) {
            $this->assertStringContainsString('href="'.$links[$chave].'"', $menu, "Item {$chave} deveria aparecer.");
        }
        foreach ($ausentes as $chave) {
            $this->assertStringNotContainsString('href="'.$links[$chave].'"', $menu, "Item {$chave} não deveria aparecer.");
        }
    }

    public function test_gestora_ve_acervo_auditoria_e_prototipo(): void
    {
        $html = $this->actingAs($this->usuario('gestora'))->get('/')->assertOk()->getContent();

        $this->assertItens($this->menuDe($html), ['acervo', 'auditoria', 'prototipo'], ['usuarios']);
        $this->assertStringContainsString('Gestora de arquivo', $html);
    }

    public function test_comissao_ve_so_o_acervo(): void
    {
        $html = $this->actingAs($this->usuario('comissao'))->get('/')->assertOk()->getContent();

        $this->assertItens($this->menuDe($html), ['acervo'], ['auditoria', 'usuarios', 'prototipo']);
    }

    public function test_consulta_ve_so_o_acervo(): void
    {
        $html = $this->actingAs($this->usuario('consulta'))->get('/')->assertOk()->getContent();

        $this->assertItens($this->menuDe($html), ['acervo'], ['auditoria', 'usuarios', 'prototipo']);
    }

    public function test_ouvidoria_ve_so_o_acervo(): void
    {
        $html = $this->actingAs($this->usuario('ouvidoria'))->get('/')->assertOk()->getContent();

        $this->assertItens($this->menuDe($html), ['acervo'], ['auditoria', 'usuarios', 'prototipo']);
    }

    public function test_operador_ve_so_o_acervo(): void
    {
        $html = $this->actingAs($this->usuario('operador'))->get('/')->assertOk()->getContent();

        $this->assertItens($this->menuDe($html), ['acervo'], ['auditoria', 'usuarios', 'prototipo']);
    }

    public function test_auditor_ve_acervo_e_auditoria(): void
    {
        $html = $this->actingAs($this->usuario('auditor'))->get('/')->assertOk()->getContent();

        $this->assertItens($this->menuDe($html), ['acervo', 'auditoria'], ['usuarios', 'prototipo']);
    }

    public function test_admin_ve_todos_os_itens(): void
    {
        $html = $this->actingAs($this->usuario('admin'))->get('/')->assertOk()->getContent();

        $this->assertItens($this->menuDe($html), ['acervo', 'auditoria', 'usuarios', 'prototipo'], []);
        $this->assertStringContainsString('Administrador do sistema', $html);
    }

    public function test_item_da_pagina_atual_recebe_aria_current(): void
    {
        $this->actingAs($this->usuario('admin'))->get('/auditoria')
            ->assertOk()
            ->assertSee('href="'.route('auditoria').'" aria-current="page"', false);
    }

    public function test_visitante_nao_ve_menu_nem_papel(): void
    {
        $this->get('/entrar')
            ->assertOk()
            ->assertDontSee('aria-label="Principal"', false);
    }
}
