<?php

namespace Tests\Feature;

use App\Http\Middleware\EhPlataforma;
use App\Models\Auditoria;
use App\Models\Orgao;
use App\Models\PedidoProposta;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Grupo 2: pedidos de proposta do site no painel da plataforma, prazo de guarda de 2 anos (LGPD), teste de envio
 * de e-mail e as tarefas agendadas. Dados fictícios.
 */
class PedidosPropostaPainelTest extends TestCase
{
    use RefreshDatabase;

    private function pedido(string $nome, int $diasAtras = 0): PedidoProposta
    {
        $p = PedidoProposta::query()->create([
            'nome' => $nome, 'cargo' => 'Secretária de Administração', 'orgao' => 'Prefeitura de Exemplo', 'uf' => 'MA',
            'email' => 'contato@prefeitura.exemplo.gov.br', 'whatsapp' => '(98) 99999-0000', 'tamanho' => '100_500',
            'mensagem' => "Temos cerca de 300 caixas.\nPodemos conversar?", 'consentimento_em' => now(),
        ]);
        $p->forceFill(['created_at' => now()->subDays($diasAtras)])->saveQuietly();

        return $p;
    }

    private function equipe(): User
    {
        return User::factory()->create(['email' => 'equipe.propostas@teste.exemplo.gov.br', 'perfil' => 'plataforma', 'orgao_id' => null, 'ativo' => true]);
    }

    public function test_equipe_da_plataforma_ve_os_pedidos_e_a_consulta_vai_para_a_auditoria(): void
    {
        $this->pedido('Maria Teste');
        $this->pedido('João Antigo', 40);
        $equipe = $this->equipe();
        $sessao = [EhPlataforma::SESSAO_SEGUNDO_FATOR => ['id' => $equipe->id, 'em' => time()]];

        $html = $this->actingAs($equipe)->withSession($sessao)->get('/plataforma/propostas')->assertOk()->getContent();
        $this->assertStringContainsString('Maria Teste', $html);
        $this->assertStringContainsString('João Antigo', $html);
        $this->assertStringContainsString('100 a 500 caixas', $html);
        $this->assertStringContainsString('href="mailto:contato@prefeitura.exemplo.gov.br"', $html);
        $this->assertStringContainsString('2 anos depois de recebido', $html);
        $this->assertMatchesRegularExpression('#<b>2</b><span>pedidos guardados#', $html);
        $this->assertMatchesRegularExpression('#<b>1</b><span>nos últimos 30 dias#', $html);
        $this->assertStringContainsString('href="'.route('plataforma.propostas').'"', $html, 'Item no menu da plataforma.');

        $this->get('/plataforma/propostas')->assertOk(); // segunda vez em 10 minutos: um registro só
        $this->assertSame(1, Auditoria::query()->where('acao', 'plataforma.propostas_consultadas')->where('usuario_id', $equipe->id)->count());
    }

    public function test_so_a_equipe_com_segundo_fator_ve_os_pedidos(): void
    {
        $this->pedido('Maria Teste');
        $orgao = Orgao::create(['nome' => 'Prefeitura de Teste', 'sigla' => 'TST', 'uf' => 'MA']);
        $admin = User::create(['name' => 'Admin', 'email' => 'admin.propostas@teste.exemplo.gov.br', 'password' => 'senha-de-teste-123',
            'orgao_id' => $orgao->id, 'perfil' => 'admin', 'fundo_id' => null, 'ativo' => true]);

        $this->get('/plataforma/propostas')->assertRedirect('/entrar?motivo=sessao');
        $this->actingAs($admin)->get('/plataforma/propostas')->assertForbidden();
        $this->actingAs($this->equipe())->get('/plataforma/propostas')->assertRedirect(route('entrar')); // sem o código do autenticador
    }

    public function test_pedidos_com_mais_de_dois_anos_sao_apagados(): void
    {
        $recente = $this->pedido('Recente', 729);
        $this->pedido('Vencido', 731);

        $this->artisan('acervium:limpar-propostas')->expectsOutputToContain('1 pedido(s) de proposta com mais de 730 dias apagado(s).')->assertSuccessful();

        $this->assertSame([$recente->id], PedidoProposta::query()->pluck('id')->all());
        $this->get('/privacidade')->assertSee('2 anos depois do pedido');
    }

    public function test_teste_de_email_envia_para_o_destino_ou_para_o_proposta_email(): void
    {
        config(['mail.default' => 'array', 'acervium.proposta_email' => 'comercial@acervium.exemplo.com.br']);

        $this->artisan('acervium:testar-email', ['destino' => 'equipe@acervium.exemplo.com.br'])->expectsOutputToContain('Enviado para equipe@acervium.exemplo.com.br')->assertSuccessful();
        $this->artisan('acervium:testar-email')->expectsOutputToContain('Enviado para comercial@acervium.exemplo.com.br')->assertSuccessful();

        $enviados = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(2, $enviados);
        $this->assertSame('Acervium: teste de envio de e-mail', $enviados[0]->getOriginalMessage()->getSubject());

        $this->artisan('acervium:testar-email', ['destino' => 'nao-e-email'])->assertFailed();
        config(['acervium.proposta_email' => null]);
        $this->artisan('acervium:testar-email')->assertFailed();
    }

    public function test_tarefas_agendadas_limpeza_diaria_e_ocr_so_com_chave(): void
    {
        $eventos = collect(app(Schedule::class)->events());
        $limpeza = $eventos->first(fn ($e) => str_contains((string) $e->command, 'acervium:limpar-propostas'));
        $this->assertNotNull($limpeza, 'Limpeza dos pedidos agendada.');
        $this->assertSame('0 4 * * *', $limpeza->expression);

        $ocr = $eventos->first(fn ($e) => str_contains((string) $e->command, 'acervium:ocr-resultados'));
        config(['acervium.ocr.chave' => null]);
        $this->assertFalse($ocr->filtersPass($this->app), 'Sem a chave do OCR, o comando não roda (não enche o log).');
        config(['acervium.ocr.chave' => str_repeat('k', 32)]);
        $this->assertTrue($ocr->filtersPass($this->app));
    }
}
