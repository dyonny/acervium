<?php

namespace Tests\Feature;

use App\Http\Middleware\EhPlataforma;
use App\Models\Auditoria;
use App\Models\Contrato;
use App\Models\EtapaImplantacao;
use App\Models\Orgao;
use App\Models\PacoteExportacao;
use App\Models\Plano;
use App\Models\User;
use App\Models\Volume;
use App\Servicos\Plataforma\Preservacao;
use App\Support\Modulos;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\AcervoDeDemonstracao;
use Tests\TestCase;

/**
 * Painel da plataforma: login com segundo fator, acesso só da equipe, cadastro do cliente, contrato e plano,
 * módulos que ligam e desligam funções de verdade, implantação, preservação digital, devolução e "Meu contrato".
 */
class PlataformaTest extends TestCase
{
    use AcervoDeDemonstracao;
    use RefreshDatabase;

    private User $equipe;

    private string $segredo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->semearAcervo();
        Modulos::esquecer();
        $this->segredo = Totp::novoSegredo();
        $this->equipe = User::factory()->create(['email' => 'equipe@teste.exemplo.gov.br', 'password' => 'senha-da-equipe-123', 'perfil' => 'plataforma', 'orgao_id' => null, 'ativo' => true]);
        $this->equipe->forceFill(['totp_secret' => $this->segredo])->save();
    }

    private function naPlataforma(): self
    {
        return $this->actingAs($this->equipe)->withSession([EhPlataforma::SESSAO_SEGUNDO_FATOR => ['id' => $this->equipe->id, 'em' => time()]]);
    }

    private function ros(): Orgao
    {
        return Orgao::query()->where('sigla', 'ROS')->firstOrFail();
    }

    public function test_login_da_equipe_exige_o_codigo_do_autenticador_e_o_codigo_nao_vale_duas_vezes(): void
    {
        $this->post('/entrar', ['email' => 'equipe@teste.exemplo.gov.br', 'password' => 'senha-da-equipe-123'])->assertRedirect('/entrar/codigo');
        $this->assertGuest();
        $this->get('/entrar/codigo')->assertOk()->assertSee('Código do autenticador');
        $this->post('/entrar/codigo', ['codigo' => '000000'])->assertSessionHasErrors('codigo');
        $this->assertGuest();

        $codigo = Totp::codigo($this->segredo);
        $this->post('/entrar/codigo', ['codigo' => $codigo])->assertRedirect('/plataforma');
        $this->assertAuthenticatedAs($this->equipe);
        $this->get('/plataforma')->assertOk()->assertSee('Painel da plataforma');

        // Sair e tentar de novo com o mesmo código: recusado.
        $this->post('/sair');
        $this->post('/entrar', ['email' => 'equipe@teste.exemplo.gov.br', 'password' => 'senha-da-equipe-123']);
        $this->post('/entrar/codigo', ['codigo' => $codigo])->assertSessionHasErrors('codigo');
        $this->assertGuest();
        $this->assertSame(1, Auditoria::query()->where('acao', 'login.ok')->where('usuario_id', $this->equipe->id)->count());
    }

    public function test_so_a_equipe_com_segundo_fator_entra_no_painel(): void
    {
        $this->actingAs($this->usuario('admin'))->get('/plataforma')->assertForbidden();
        $this->actingAs($this->equipe)->get('/plataforma')->assertRedirect('/entrar');
        $semSegredo = User::factory()->create(['email' => 'sem-segredo@teste.exemplo.gov.br', 'password' => 'senha-da-equipe-123', 'perfil' => 'plataforma', 'orgao_id' => null, 'ativo' => true]);
        $this->post('/entrar', ['email' => $semSegredo->email, 'password' => 'senha-da-equipe-123'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $painel = $this->naPlataforma()->get('/plataforma')->assertOk();
        $painel->assertSee('Prefeitura Municipal de Rosário – MA')->assertSee('Câmara Municipal de Rosário – MA')->assertSee('Completo')->assertSee('Essencial');
        $painel->assertDontSee('Reforma da Escola Municipal', false); // nenhum conteúdo de documento
    }

    public function test_cadastro_de_cliente_cria_a_implantacao_e_vai_para_a_auditoria_do_cliente(): void
    {
        $this->naPlataforma()->post('/plataforma/clientes', ['nome' => 'Prefeitura Municipal Fictícia de Exemplo', 'sigla' => 'pmfe', 'tipo' => 'prefeitura', 'uf' => 'ma', 'codigo_ibge' => '2100000'])
            ->assertRedirect();
        $novo = Orgao::query()->where('sigla', 'PMFE')->firstOrFail();
        $this->assertSame('implantacao', $novo->situacao);
        $this->assertSame('MA', $novo->uf);
        $this->assertSame(array_keys(EtapaImplantacao::PADRAO), $novo->etapas()->pluck('codigo')->all());
        $this->assertSame($novo->id, Auditoria::query()->where('acao', 'plataforma.cliente_criado')->value('orgao_id'));
        $this->naPlataforma()->post('/plataforma/clientes', ['nome' => 'Repetido', 'sigla' => 'PMFE', 'tipo' => 'prefeitura', 'uf' => 'MA'])->assertSessionHasErrors('sigla');

        // Sem contrato: só o básico. Todas as etapas concluídas: passa a ativo.
        $this->assertSame([], array_keys(array_filter(Modulos::efetivos($novo))));
        foreach ($novo->etapas as $e) {
            $this->naPlataforma()->post('/plataforma/clientes/'.$novo->id.'/etapas/'.$e->id, ['realizado_em' => now()->toDateString()])->assertRedirect();
        }
        $this->assertSame('ativo', $novo->refresh()->situacao);
    }

    public function test_plano_e_excecoes_ligam_e_desligam_funcoes_de_verdade(): void
    {
        $ros = $this->ros();
        $gestora = $this->usuario('gestora');
        $this->actingAs($gestora)->get('/lai')->assertOk();

        // Desligar o portal LAI só para Rosário: a tela some do menu e a API recusa.
        $this->naPlataforma()->post('/plataforma/clientes/'.$ros->id.'/modulos', ['modulo' => ['portal_lai' => 'desligado']])->assertRedirect();
        Modulos::esquecer();
        $this->actingAs($gestora)->get('/lai')->assertForbidden();
        $this->actingAs($gestora)->getJson('/api/lai/pedidos')->assertForbidden()->assertJsonPath('message', 'O plano contratado não inclui: Pedidos LAI e portal da transparência.');
        $this->assertNotContains('lai', array_column(\App\Support\Menu::para($gestora->fresh(), '/'), 'chave'));
        // A mudança feita pela plataforma aparece na trilha do próprio cliente.
        $registro = Auditoria::query()->where('acao', 'plataforma.modulos')->first();
        $this->assertSame($ros->id, $registro->orgao_id);
        $this->assertNotContains('portal_lai', $registro->detalhes['ligados']);

        // Contrato novo com o plano Essencial (sem exportação nem celular): o anterior fica encerrado, não apagado.
        $this->naPlataforma()->post('/plataforma/clientes/'.$ros->id.'/modulos', ['modulo' => ['portal_lai' => 'plano']]);
        $essencial = Plano::query()->where('codigo', 'essencial')->value('id');
        $this->naPlataforma()->post('/plataforma/clientes/'.$ros->id.'/contrato', ['plano_id' => $essencial, 'numero' => 'DEMO-099/2026', 'inicio' => now()->subDay()->toDateString(),
            'fim' => now()->addYear()->toDateString(), 'forma_cobranca' => 'mensal', 'valor_mensal' => 9000])->assertRedirect();
        Modulos::esquecer();
        $this->assertEquals(['vigente' => 1, 'encerrado' => 1], Contrato::query()->where('orgao_id', $ros->id)->get()->countBy('situacao')->all());
        $this->actingAs($gestora)->get('/lai')->assertOk();
        $this->actingAs($gestora)->getJson('/api/gestao/exportacoes')->assertForbidden();
        $this->actingAs($this->usuario('operador'))->get('/campo')->assertForbidden();
        $this->actingAs($gestora)->putJson('/api/configuracao/organizacao', ['modulos_ia' => ['assistente' => true]])->assertStatus(422);
    }

    public function test_preservacao_mede_o_espaco_e_acusa_arquivo_adulterado(): void
    {
        Storage::fake('local');
        $ros = $this->ros();
        $volume = Volume::query()->where('status', 'certificado')->whereHas('dossie', fn ($q) => $q->where('codigo', 'PA-0310-2017'))->firstOrFail();
        Storage::disk('local')->put($volume->caminho_pdfa, str_repeat('x', 2048)); // hash diferente do certificado

        $this->naPlataforma()->post('/plataforma/clientes/'.$ros->id.'/medicao')->assertRedirect();
        $this->assertSame(2048, $ros->medicoes()->value('bytes'));
        $ocupacao = app(Preservacao::class)->ocupacao($ros);
        $this->assertSame(3000 * Preservacao::GB, $ocupacao['contratado_bytes']);

        $this->naPlataforma()->post('/plataforma/clientes/'.$ros->id.'/integridade')->assertRedirect();
        $v = $ros->verificacoes()->first();
        $this->assertSame(1, $v->conferidos);
        $this->assertSame(1, $v->falhas);
        $this->assertSame(3, $v->ausentes, 'Os outros 3 volumes certificados não têm arquivo no disco de teste.');
        $this->artisan('acervium:verificar-integridade')->assertFailed();
        $alertas = collect(app(\App\Servicos\Plataforma\PainelPlataforma::class)->resumo($ros)['alertas'])->pluck('texto')->implode(' | ');
        $this->assertStringContainsString('Integridade: 1 arquivo(s) com hash diferente do certificado.', $alertas);

        // Endereço do local nunca guarda credencial.
        $this->naPlataforma()->post('/plataforma/clientes/'.$ros->id.'/locais', ['papel' => 'principal', 'provedor' => 'X', 'regiao' => 'Y', 'situacao' => 'ok', 'endereco' => 'bucket?secret=abc'])
            ->assertSessionHasErrors('endereco');
    }

    public function test_devolucao_so_com_pacote_e_define_o_prazo_para_eliminar_os_dados(): void
    {
        $ros = $this->ros();
        $this->naPlataforma()->post('/plataforma/clientes/'.$ros->id.'/devolucao', ['devolvido_em' => now()->toDateString()])->assertSessionHasErrors('regra');
        PacoteExportacao::query()->create(['orgao_id' => $ros->id, 'finalidade' => 'devolucao', 'caminho' => 'exportacoes/ROS/x', 'hash_manifesto' => str_repeat('a', 64), 'dossies' => 5, 'volumes' => 6, 'bytes' => 1]);
        $this->naPlataforma()->post('/plataforma/clientes/'.$ros->id.'/devolucao', ['devolvido_em' => now()->toDateString()])->assertRedirect();
        $ros->refresh();
        $this->assertSame('encerramento', $ros->situacao);
        $this->assertSame(now()->addDays(90)->toDateString(), $ros->eliminar_dados_ate->toDateString());
    }

    public function test_trilha_do_cliente_mostra_a_equipe_sem_nome_nem_ip_e_endereco_sem_credencial(): void
    {
        $ros = $this->ros();
        $this->naPlataforma()->post('/plataforma/clientes/'.$ros->id.'/contatos', ['papel' => 'responsavel_tecnico', 'nome' => 'Técnico fictício'])->assertRedirect();
        $itens = $this->actingAs($this->usuario('gestora'))->getJson('/api/auditoria')->assertOk()->json('itens');
        $daPlataforma = collect($itens)->firstWhere('acao', 'plataforma.cliente_alterado');
        $this->assertSame('Equipe da plataforma', $daPlataforma['usuario']);
        $this->assertNull($daPlataforma['ip']);

        foreach (['https://usuario:senha@host/bucket', 's3://AKIA@bucket', 'bucket token=x'] as $endereco) {
            $this->naPlataforma()->post('/plataforma/clientes/'.$ros->id.'/locais', ['papel' => 'replica', 'provedor' => 'X', 'regiao' => 'Y', 'situacao' => 'ok', 'endereco' => $endereco])
                ->assertSessionHasErrors('endereco');
        }
        $this->naPlataforma()->post('/plataforma/clientes/'.$ros->id.'/locais', ['papel' => 'replica', 'provedor' => 'X', 'regiao' => 'Y', 'situacao' => 'ok', 'endereco' => 's3://acervium-ros/replica'])
            ->assertSessionHasNoErrors();
    }

    public function test_sinal_do_segundo_fator_e_do_proprio_usuario_e_expira(): void
    {
        $outro = User::factory()->create(['perfil' => 'plataforma', 'orgao_id' => null, 'ativo' => true]);
        $this->actingAs($this->equipe)->withSession([EhPlataforma::SESSAO_SEGUNDO_FATOR => ['id' => $outro->id, 'em' => time()]])->get('/plataforma')->assertRedirect('/entrar');
        $this->actingAs($this->equipe)->withSession([EhPlataforma::SESSAO_SEGUNDO_FATOR => ['id' => $this->equipe->id, 'em' => time() - 9 * 3600]])->get('/plataforma')->assertRedirect('/entrar');
    }

    public function test_meu_contrato_mostra_ao_admin_do_cliente_e_so_a_ele(): void
    {
        $this->actingAs($this->usuario('admin'))->get('/meu-contrato')->assertOk()->assertSee('DEMO-012/2026')->assertSee('Completo')->assertSee('Rio de Janeiro');
        $this->actingAs($this->usuario('gestora'))->get('/meu-contrato')->assertForbidden();
        $this->assertContains('meu_contrato', array_column(\App\Support\Menu::para($this->usuario('admin'), '/'), 'chave'));
    }
}
