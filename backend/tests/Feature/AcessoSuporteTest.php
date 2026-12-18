<?php

namespace Tests\Feature;

use App\Http\Middleware\EhPlataforma;
use App\Models\Auditoria;
use App\Models\Orgao;
use App\Models\User;
use App\Support\AcessoSuporte;
use App\Support\Modulos;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AcervoDeDemonstracao;
use Tests\TestCase;

/**
 * "Acessar" na lista de clientes: a equipe da plataforma entra no sistema do cliente como administrador dele,
 * só na memória da requisição (o banco continua com perfil "plataforma" e sem órgão), com faixa de aviso,
 * prazo e auditoria de início e fim.
 */
class AcessoSuporteTest extends TestCase
{
    use AcervoDeDemonstracao;
    use RefreshDatabase;

    private User $equipe;

    protected function setUp(): void
    {
        parent::setUp();
        $this->semearAcervo();
        Modulos::esquecer();
        $this->equipe = User::factory()->create(['email' => 'equipe@teste.exemplo.gov.br', 'password' => 'senha-da-equipe-123', 'perfil' => 'plataforma', 'orgao_id' => null, 'ativo' => true]);
        $this->equipe->forceFill(['totp_secret' => Totp::novoSegredo()])->save();
    }

    private function naPlataforma(): self
    {
        return $this->actingAs($this->equipe)->withSession([EhPlataforma::SESSAO_SEGUNDO_FATOR => ['id' => $this->equipe->id, 'em' => time()]]);
    }

    private function ros(): Orgao
    {
        return Orgao::query()->where('sigla', 'ROS')->firstOrFail();
    }

    public function test_lista_de_clientes_tem_o_botao_de_acessar_antes_dos_alertas(): void
    {
        $html = $this->naPlataforma()->get('/plataforma')->assertOk()->getContent();

        $this->assertStringContainsString(route('plataforma.cliente.acessar', $this->ros()->id), $html);
        $this->assertLessThan(strpos($html, '<th scope="col">Alertas</th>'), strpos($html, '<th scope="col">Sistema</th>'));
    }

    public function test_sem_acesso_aberto_a_equipe_continua_fora_das_telas_do_cliente(): void
    {
        $this->naPlataforma()->get('/')->assertRedirect('/plataforma');
        $this->naPlataforma()->getJson('/api/dossies')->assertForbidden();
    }

    public function test_acessar_abre_o_sistema_do_cliente_como_administrador_e_nada_vai_para_o_banco(): void
    {
        $ros = $this->ros();

        $this->naPlataforma()->post(route('plataforma.cliente.acessar', $ros))->assertRedirect(route('inicio'));
        $this->assertSame(1, Auditoria::query()->where('acao', 'plataforma.acesso_cliente.inicio')->where('usuario_id', $this->equipe->id)->count());

        $this->get('/')->assertOk()->assertSee('cli-suporte', false)->assertSee('Voltar ao painel da plataforma')->assertDontSee('Segurança da conta');
        $this->get('/usuarios')->assertOk();
        $this->getJson('/api/dossies')->assertOk();

        $this->equipe->refresh();
        $this->assertSame('plataforma', $this->equipe->perfil, 'O perfil da equipe não pode mudar no banco.');
        $this->assertNull($this->equipe->orgao_id, 'A equipe não pode ficar vinculada ao órgão no banco.');
    }

    public function test_seguranca_da_conta_nao_abre_durante_o_acesso(): void
    {
        $this->naPlataforma()->post(route('plataforma.cliente.acessar', $this->ros()));

        $this->get('/conta/seguranca')->assertForbidden();
    }

    public function test_voltar_ao_painel_encerra_o_acesso_e_registra_na_auditoria(): void
    {
        $this->naPlataforma()->post(route('plataforma.cliente.acessar', $this->ros()));

        $this->post(route('plataforma.acesso.sair'))->assertRedirect(route('plataforma').'#clientes');
        $this->assertSame(1, Auditoria::query()->where('acao', 'plataforma.acesso_cliente.fim')->count());
        $this->get('/')->assertRedirect('/plataforma');
    }

    public function test_acesso_vencido_nao_abre_o_sistema_do_cliente(): void
    {
        $this->naPlataforma()->withSession([AcessoSuporte::SESSAO => ['usuario' => $this->equipe->id, 'orgao' => $this->ros()->id, 'ate' => time() - 1]])
            ->get('/')->assertRedirect('/plataforma');
    }

    public function test_cliente_suspenso_nao_abre(): void
    {
        $ros = $this->ros();
        $ros->forceFill(['situacao' => 'suspenso'])->save();

        $this->naPlataforma()->post(route('plataforma.cliente.acessar', $ros))->assertRedirect(route('plataforma').'#clientes');
        $this->assertSame(0, Auditoria::query()->where('acao', 'plataforma.acesso_cliente.inicio')->count());
    }

    public function test_usuario_de_cliente_nao_usa_o_acesso(): void
    {
        $admin = $this->usuario('admin');

        $this->actingAs($admin)->post(route('plataforma.cliente.acessar', $this->ros()))->assertForbidden();
    }
}
