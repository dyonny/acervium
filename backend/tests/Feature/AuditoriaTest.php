<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Orgao;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuditoriaTest extends TestCase
{
    use RefreshDatabase;

    private User $gestora;
    private User $auditor;
    private User $consulta;

    private Orgao $orgao;

    protected function setUp(): void
    {
        parent::setUp();

        $orgao = $this->orgao = Orgao::create(['nome' => 'Prefeitura de Teste', 'sigla' => 'TST', 'uf' => 'MA']);

        $this->gestora = $this->usuario('gestora', $orgao->id);
        $this->auditor = $this->usuario('auditor', $orgao->id);
        $this->consulta = $this->usuario('consulta', $orgao->id);
    }

    private function usuario(string $perfil, int $orgaoId): User
    {
        return User::create([
            'name' => ucfirst($perfil), 'email' => "{$perfil}@teste.exemplo.gov.br", 'password' => 'senha-de-teste-123',
            'orgao_id' => $orgaoId, 'perfil' => $perfil, 'fundo_id' => null, 'ativo' => true,
        ]);
    }

    public function test_consulta_recebe_403_na_lista_e_na_integridade(): void
    {
        $this->actingAs($this->consulta)->getJson('/api/auditoria')
            ->assertForbidden()
            ->assertJson(['mensagem' => 'Acesso negado.']);

        $this->actingAs($this->consulta)->getJson('/api/auditoria/integridade')->assertForbidden();
    }

    public function test_gestora_recebe_lista_paginada_com_sistema_para_evento_sem_usuario(): void
    {
        Auditoria::registrar(null, 'login.falha', null, ['email_informado' => 'x@y.z'], '10.0.0.1', orgaoId: $this->orgao->id);
        $this->actingAs($this->consulta)->getJson('/api/documentos');

        $resposta = $this->actingAs($this->gestora)->getJson('/api/auditoria')
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('pagina', 1)
            ->assertJsonPath('ultima_pagina', 1);

        $itens = $resposta->json('itens');
        $this->assertCount(2, $itens);
        $this->assertSame('consulta', strtolower($itens[0]['usuario']));
        $this->assertSame('documentos.listado', $itens[0]['acao']);
        $this->assertSame('sistema', $itens[1]['usuario']);
        $this->assertSame('login.falha', $itens[1]['acao']);
        $this->assertSame('10.0.0.1', $itens[1]['ip']);
        $this->assertArrayHasKey('registrado_em', $itens[1]);
    }

    public function test_auditor_tambem_le_a_lista_e_a_integridade(): void
    {
        $this->actingAs($this->auditor)->getJson('/api/auditoria')->assertOk()->assertJsonPath('total', 0);
        $this->actingAs($this->auditor)->getJson('/api/auditoria/integridade')
            ->assertOk()
            ->assertExactJson(['integra' => true, 'primeiro_invalido' => null]);
    }

    public function test_filtro_de_acao_aceita_so_acoes_conhecidas(): void
    {
        Auditoria::registrar(null, 'login.falha', orgaoId: $this->orgao->id);
        Auditoria::registrar(null, 'logout', orgaoId: $this->orgao->id);

        $this->actingAs($this->gestora)->getJson('/api/auditoria?acao=logout')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('itens.0.acao', 'logout');

        $this->actingAs($this->gestora)->getJson('/api/auditoria?acao=drop_table')->assertUnprocessable();
    }

    public function test_trocar_o_orgao_de_um_registro_quebra_a_cadeia(): void
    {
        $outro = Orgao::create(['nome' => 'Câmara de Teste', 'sigla' => 'CMT2', 'uf' => 'MA']);
        Auditoria::registrar(null, 'logout', orgaoId: $this->orgao->id);
        $alvo = Auditoria::registrar(null, 'login.ok', orgaoId: $this->orgao->id);
        $this->assertNull(Auditoria::verificarCadeia());
        DB::table('auditoria')->where('id', $alvo->id)->update(['orgao_id' => $outro->id]);
        $this->assertSame($alvo->id, Auditoria::verificarCadeia(), 'Mudar o órgão (esconder o evento do cliente) é adulteração.');
    }

    public function test_cada_orgao_le_so_a_sua_trilha(): void
    {
        $outro = Orgao::create(['nome' => 'Câmara de Teste', 'sigla' => 'CMT', 'uf' => 'MA']);
        $gestoraOutra = User::create(['name' => 'Gestora outra', 'email' => 'gestora-outra@teste.exemplo.gov.br', 'password' => 'senha-de-teste-123',
            'orgao_id' => $outro->id, 'perfil' => 'gestora', 'fundo_id' => null, 'ativo' => true]);
        $this->actingAs($this->consulta)->getJson('/api/documentos');
        $this->actingAs($gestoraOutra)->getJson('/api/documentos');
        Auditoria::registrar(null, 'login.falha', null, ['email_informado' => 'desconhecido@x.y']); // sem órgão: de ninguém

        $deTeste = $this->actingAs($this->gestora)->getJson('/api/auditoria')->assertOk()->json('itens');
        $daCamara = $this->actingAs($gestoraOutra)->getJson('/api/auditoria')->assertOk()->json('itens');
        $this->assertSame(['documentos.listado'], array_column($deTeste, 'acao'));
        $this->assertSame('Consulta', $deTeste[0]['usuario']);
        $this->assertContains('documentos.listado', array_column($daCamara, 'acao'));
        $this->assertNotContains('Consulta', array_column($daCamara, 'usuario'));
        $this->assertNotContains('login.falha', array_column($daCamara, 'acao'));

        // Falha de login com e-mail de usuário conhecido vai para a trilha do órgão dele.
        $this->post('/entrar', ['email' => 'consulta@teste.exemplo.gov.br', 'password' => 'errada-123']);
        $this->assertSame($this->orgao->id, Auditoria::query()->where('acao', 'login.falha')->latest('id')->value('orgao_id'));
    }

    public function test_integridade_fica_true_e_depois_aponta_a_adulteracao_no_banco(): void
    {
        Auditoria::registrar(null, 'login.falha');
        Auditoria::registrar(null, 'login.ok', null, [], '10.0.0.2');
        $alterado = Auditoria::registrar(null, 'logout');
        Auditoria::registrar(null, 'login.ok');

        $this->actingAs($this->gestora)->getJson('/api/auditoria/integridade')
            ->assertOk()
            ->assertExactJson(['integra' => true, 'primeiro_invalido' => null]);

        // Adulteração direta, fora do modelo (que já bloqueia update e delete).
        DB::table('auditoria')->where('id', $alterado->id)->update(['alvo' => 'adulterado']);

        $this->actingAs($this->gestora)->getJson('/api/auditoria/integridade')
            ->assertOk()
            ->assertExactJson(['integra' => false, 'primeiro_invalido' => $alterado->id]);
    }
}
