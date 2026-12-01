<?php

namespace Tests\Feature;

use App\Models\Documento;
use App\Models\Orgao;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AcervoDeDemonstracao;
use Tests\TestCase;

/**
 * Multi-órgão de verdade: cada cliente vê só o que é dele (documentos antigos, dossiês, usuários, auditoria),
 * usuário de cliente sem órgão não entra, e a equipe da plataforma não usa as telas dos clientes.
 */
class MultiOrgaoTest extends TestCase
{
    use AcervoDeDemonstracao;
    use RefreshDatabase;

    private Orgao $outro;

    protected function setUp(): void
    {
        parent::setUp();
        $this->semearAcervo();
        $this->seed(\Database\Seeders\DocumentosSeeder::class);
        $this->outro = Orgao::query()->create(['nome' => 'Câmara Municipal Fictícia', 'sigla' => 'CMF', 'uf' => 'MA', 'tipo' => 'camara']);
    }

    private function deOutroOrgao(string $perfil): User
    {
        return User::factory()->create(['perfil' => $perfil, 'orgao_id' => $this->outro->id, 'fundo_id' => null, 'ativo' => true]);
    }

    public function test_cliente_nao_ve_documentos_nem_dossies_de_outro_cliente(): void
    {
        $this->assertGreaterThan(0, $this->actingAs($this->usuario('admin'))->getJson('/api/documentos')->assertOk()->json('total'));
        $adminOutro = $this->deOutroOrgao('admin');
        $this->actingAs($adminOutro)->getJson('/api/documentos')->assertOk()->assertJsonPath('total', 0);
        $codigo = Documento::query()->value('codigo');
        $this->actingAs($adminOutro)->getJson('/api/documentos/'.$codigo)->assertNotFound();
        $this->actingAs($adminOutro)->getJson('/api/dossies')->assertOk()->assertJsonPath('dossies', []);
        $this->actingAs($adminOutro)->getJson('/api/dossies/PA-0458-2019')->assertNotFound();
        $this->actingAs($adminOutro)->getJson('/api/busca/folhas?q=alvará')->assertOk()->assertJsonPath('total', 0);
    }

    public function test_admin_ve_e_altera_so_os_usuarios_do_proprio_orgao(): void
    {
        $adminRos = $this->usuario('admin');
        $deFora = $this->deOutroOrgao('consulta');

        $this->actingAs($adminRos)->get('/usuarios')->assertOk()->assertDontSee($deFora->email);
        $this->actingAs($adminRos)->get('/usuarios/'.$deFora->id.'/editar')->assertNotFound();
        $this->actingAs($adminRos)->put('/usuarios/'.$deFora->id, ['name' => 'Invadido', 'perfil' => 'admin', 'ativo' => '1'])->assertNotFound();
        $this->assertNotSame('Invadido', $deFora->fresh()->name);

        // Usuário novo nasce no órgão de quem cadastrou, e a secretaria precisa ser do mesmo órgão.
        \Illuminate\Support\Facades\Notification::fake();
        $this->actingAs($this->deOutroOrgao('admin'))->post('/usuarios', ['name' => 'Novo da Câmara', 'email' => 'novo-camara@teste.exemplo.gov.br', 'perfil' => 'consulta', 'ativo' => '1'])->assertRedirect();
        $this->assertSame($this->outro->id, User::query()->where('email', 'novo-camara@teste.exemplo.gov.br')->value('orgao_id'));
        $fundoRos = \App\Models\Fundo::query()->where('sigla', 'SEFIN')->value('id');
        $this->actingAs($this->deOutroOrgao('admin'))->post('/usuarios', ['name' => 'Outro', 'email' => 'outro-camara@teste.exemplo.gov.br', 'perfil' => 'consulta', 'fundo_id' => $fundoRos, 'ativo' => '1'])
            ->assertSessionHasErrors('fundo_id');
    }

    public function test_secretarias_do_acervo_e_cliente_suspenso(): void
    {
        \App\Models\Fundo::query()->create(['orgao_id' => $this->outro->id, 'nome' => 'Secretaria da Câmara Fictícia', 'sigla' => 'SCF', 'nome_curto' => 'Secretaria da Câmara']);
        $this->actingAs($this->usuario('consulta'))->get('/')->assertOk()->assertSee('Finanças e Tributação')->assertDontSee('Secretaria da Câmara');

        // Cliente suspenso ou encerrado não entra; em encerramento ainda entra (para gerar a devolução).
        $adminOutro = $this->deOutroOrgao('admin');
        $this->outro->update(['situacao' => 'suspenso']);
        $this->actingAs($adminOutro)->get('/')->assertForbidden();
        $this->actingAs($adminOutro)->getJson('/api/dossies')->assertForbidden();
        $this->outro->update(['situacao' => 'encerramento']);
        $this->actingAs($adminOutro)->get('/')->assertOk();
    }

    public function test_sem_orgao_nao_entra_e_plataforma_vai_para_o_painel_dela(): void
    {
        $semOrgao = User::factory()->create(['perfil' => 'gestora', 'orgao_id' => null, 'ativo' => true]);
        $this->actingAs($semOrgao)->get('/')->assertForbidden();
        $this->actingAs($semOrgao)->getJson('/api/dossies')->assertForbidden();

        $plataforma = User::factory()->create(['perfil' => 'plataforma', 'orgao_id' => null, 'ativo' => true]);
        $this->actingAs($plataforma)->get('/')->assertRedirect('/plataforma');
        $this->actingAs($plataforma)->getJson('/api/documentos')->assertForbidden();
        $this->actingAs($plataforma)->getJson('/api/dossies/PA-0458-2019')->assertForbidden();
    }
}
