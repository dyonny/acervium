<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Fundo;
use App\Models\Orgao;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Gestão de usuários pelo admin: acesso restrito, cadastro com primeiro acesso e proteção da própria conta. */
class GestaoUsuariosTest extends TestCase
{
    use RefreshDatabase;

    private Orgao $orgao;

    protected function setUp(): void
    {
        parent::setUp();
        $this->orgao = Orgao::query()->create(['nome' => 'Teste', 'sigla' => 'ROS', 'uf' => 'MA']);
    }

    private function usuario(string $perfil, string $email, bool $ativo = true): User
    {
        return User::create([
            'name' => 'Pessoa '.$perfil, 'email' => $email, 'password' => 'senha-de-teste-123',
            'orgao_id' => $this->orgao->id, 'perfil' => $perfil, 'fundo_id' => null, 'ativo' => $ativo,
        ]);
    }

    public function test_somente_admin_acessa_o_cadastro(): void
    {
        $this->actingAs($this->usuario('gestora', 'g@teste.exemplo.gov.br'))
            ->get('/usuarios/novo')->assertForbidden();

        $this->actingAs($this->usuario('admin', 'a@teste.exemplo.gov.br'))
            ->get('/usuarios/novo')->assertOk()->assertSee('Novo usuário', false);
    }

    public function test_cadastro_cria_usuario_envia_link_de_primeiro_acesso_e_audita(): void
    {
        Notification::fake();
        $admin = $this->usuario('admin', 'admin@teste.exemplo.gov.br');
        $fundo = Fundo::query()->create(['orgao_id' => $this->orgao->id, 'nome' => 'Saúde', 'sigla' => 'SEMUS', 'nome_curto' => 'Saúde']);

        $this->actingAs($admin)->post('/usuarios', [
            'name' => 'Nova Pessoa',
            'email' => 'nova@teste.exemplo.gov.br',
            'perfil' => 'operador',
            'fundo_id' => $fundo->id,
            'ativo' => '1',
        ])->assertRedirect('/usuarios');

        $novo = User::query()->where('email', 'nova@teste.exemplo.gov.br')->firstOrFail();
        $this->assertSame('operador', $novo->perfil);
        $this->assertTrue($novo->ativo);
        Notification::assertSentTo($novo, ResetPassword::class);

        $registro = Auditoria::query()->where('acao', 'usuario.criado')->firstOrFail();
        $this->assertSame('usuario:'.$novo->id, $registro->alvo);
        $this->assertStringNotContainsString('nova@teste', json_encode($registro->detalhes));
    }

    public function test_admin_nao_desativa_nem_rebaixa_a_propria_conta(): void
    {
        $admin = $this->usuario('admin', 'admin@teste.exemplo.gov.br');

        $this->actingAs($admin)->put("/usuarios/{$admin->id}", [
            'name' => $admin->name,
            'perfil' => 'admin',
        ])->assertSessionHasErrors('perfil');

        $this->assertTrue($admin->fresh()->ativo);

        $this->actingAs($admin)->put("/usuarios/{$admin->id}", [
            'name' => $admin->name,
            'perfil' => 'gestora',
            'ativo' => '1',
        ])->assertSessionHasErrors('perfil');

        $this->assertSame('admin', $admin->fresh()->perfil);
    }

    public function test_admin_desativa_outro_usuario_e_ele_nao_consegue_entrar(): void
    {
        $admin = $this->usuario('admin', 'admin@teste.exemplo.gov.br');
        $alvo = $this->usuario('consulta', 'consulta@teste.exemplo.gov.br');

        $this->actingAs($admin)->put("/usuarios/{$alvo->id}", [
            'name' => $alvo->name,
            'perfil' => 'consulta',
        ])->assertRedirect('/usuarios');

        $this->assertFalse($alvo->fresh()->ativo);
        $this->assertDatabaseHas('auditoria', ['acao' => 'usuario.desativado', 'alvo' => 'usuario:'.$alvo->id]);

        $this->post('/sair');
        $this->post('/entrar', ['email' => $alvo->email, 'password' => 'senha-de-teste-123'])
            ->assertSessionHasErrors('email');
    }

    public function test_reenviar_link_de_senha_notifica_o_usuario_e_audita(): void
    {
        Notification::fake();
        $admin = $this->usuario('admin', 'admin@teste.exemplo.gov.br');
        $alvo = $this->usuario('ouvidoria', 'ouvidoria@teste.exemplo.gov.br');

        $this->actingAs($admin)->post("/usuarios/{$alvo->id}/link-senha")->assertRedirect('/usuarios');

        Notification::assertSentTo($alvo, ResetPassword::class);
        $this->assertDatabaseHas('auditoria', ['acao' => 'usuario.link_enviado', 'alvo' => 'usuario:'.$alvo->id]);
    }

    public function test_perfil_nao_admin_nao_reenvia_link(): void
    {
        $gestora = $this->usuario('gestora', 'g@teste.exemplo.gov.br');
        $alvo = $this->usuario('consulta', 'c@teste.exemplo.gov.br');

        $this->actingAs($gestora)->post("/usuarios/{$alvo->id}/link-senha")->assertForbidden();
    }
}
