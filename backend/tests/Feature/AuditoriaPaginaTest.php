<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Orgao;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AuditoriaPaginaTest extends TestCase
{
    use RefreshDatabase;

    private int $orgaoId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->orgaoId = Orgao::create(['nome' => 'Prefeitura de Teste', 'sigla' => 'TST', 'uf' => 'MA'])->id;
    }

    private function usuario(string $perfil, bool $ativo = true): User
    {
        return User::create([
            'name' => 'Usuário '.$perfil, 'email' => "{$perfil}.pagina@teste.exemplo.gov.br", 'password' => 'senha-de-teste-123',
            'orgao_id' => $this->orgaoId, 'perfil' => $perfil, 'fundo_id' => null, 'ativo' => $ativo,
        ]);
    }

    public function test_sem_sessao_redireciona_para_entrar(): void
    {
        $this->get('/auditoria')->assertRedirect('/entrar?motivo=sessao');
    }

    /** @return array<string, array{0: string}> */
    public static function perfisQueLeemAuditoria(): array
    {
        return [
            'gestora' => ['gestora'],
            'auditor' => ['auditor'],
            'admin' => ['admin'],
        ];
    }

    #[DataProvider('perfisQueLeemAuditoria')]
    public function test_perfil_permitido_recebe_a_pagina(string $perfil): void
    {
        $this->actingAs($this->usuario($perfil))->get('/auditoria')
            ->assertOk()
            ->assertSee('<h1 id="titulo-auditoria">Auditoria</h1>', false)
            ->assertSee('Verificar integridade')
            ->assertSee('aria-live="polite"', false)
            ->assertSee('js/auditoria.js', false);
    }

    /** @return array<string, array{0: string}> */
    public static function perfisSemAuditoria(): array
    {
        return [
            'comissao' => ['comissao'],
            'consulta' => ['consulta'],
            'ouvidoria' => ['ouvidoria'],
            'operador' => ['operador'],
        ];
    }

    #[DataProvider('perfisSemAuditoria')]
    public function test_perfil_sem_permissao_recebe_403(string $perfil): void
    {
        $this->actingAs($this->usuario($perfil))->get('/auditoria')->assertForbidden();
    }

    public function test_filtro_lista_exatamente_as_acoes_da_constante(): void
    {
        $resposta = $this->actingAs($this->usuario('gestora'))->get('/auditoria')->assertOk();

        foreach (Auditoria::ACOES as $acao) {
            $resposta->assertSee('<option value="'.$acao.'">', false);
        }

        $this->assertSame(count(Auditoria::ACOES), substr_count($resposta->getContent(), '<option value="') - 1);
    }

    public function test_usuario_inativo_nao_ve_a_pagina(): void
    {
        $this->actingAs($this->usuario('gestora', false))->get('/auditoria')->assertForbidden();
    }
}
