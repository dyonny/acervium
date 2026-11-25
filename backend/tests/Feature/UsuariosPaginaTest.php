<?php

namespace Tests\Feature;

use App\Models\Fundo;
use App\Models\Orgao;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UsuariosPaginaTest extends TestCase
{
    use RefreshDatabase;

    private int $orgaoId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->orgaoId = Orgao::create(['nome' => 'Prefeitura de Teste', 'sigla' => 'TST', 'uf' => 'MA'])->id;
    }

    private function usuario(string $perfil, ?int $fundoId = null, bool $ativo = true): User
    {
        return User::create([
            'name' => 'Pessoa '.$perfil, 'email' => "{$perfil}.usuarios@teste.exemplo.gov.br", 'password' => 'senha-de-teste-123',
            'orgao_id' => $this->orgaoId, 'perfil' => $perfil, 'fundo_id' => $fundoId, 'ativo' => $ativo,
        ]);
    }

    public function test_sem_sessao_redireciona_para_entrar(): void
    {
        $this->get('/usuarios')->assertRedirect('/entrar?motivo=sessao');
    }

    #[DataProvider('perfisSemUsuarios')]
    public function test_perfil_que_nao_e_admin_recebe_403(string $perfil): void
    {
        $this->actingAs($this->usuario($perfil))->get('/usuarios')->assertForbidden();
    }

    /** @return array<string, array{0: string}> */
    public static function perfisSemUsuarios(): array
    {
        return [
            'gestora' => ['gestora'],
            'comissao' => ['comissao'],
            'consulta' => ['consulta'],
            'ouvidoria' => ['ouvidoria'],
            'operador' => ['operador'],
            'auditor' => ['auditor'],
        ];
    }

    public function test_admin_ve_a_lista_com_secretaria_situacao_e_sem_senha(): void
    {
        $fundo = Fundo::create(['orgao_id' => $this->orgaoId, 'nome' => 'Finanças', 'sigla' => 'SEFIN', 'nome_curto' => 'Finanças']);
        $this->usuario('consulta', $fundo->id);
        $this->usuario('auditor', null, false);
        $admin = $this->usuario('admin');

        $this->actingAs($admin)->get('/usuarios')
            ->assertOk()
            ->assertSee('Pessoa consulta')
            ->assertSee('consulta.usuarios@teste.exemplo.gov.br')
            ->assertSee('Consulta')
            ->assertSee('Finanças')
            ->assertSee('Todas')
            ->assertSee('Inativo')
            ->assertSee('Administrador do sistema')
            ->assertDontSee('senha-de-teste-123')
            ->assertDontSee('$2y$');
    }

    public function test_pagina_oferece_cadastro_e_link_de_senha_para_o_admin(): void
    {
        $this->actingAs($this->usuario('admin'))->get('/usuarios')
            ->assertOk()
            ->assertSee('Novo usuário', false)
            ->assertSee('Enviar link de senha', false);
    }
}
