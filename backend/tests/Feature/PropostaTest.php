<?php

namespace Tests\Feature;

use App\Http\Controllers\PropostaController;
use App\Mail\NovoPedidoProposta;
use App\Models\PedidoProposta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Formulário "Pedir proposta" do site público (POST /proposta): grava o pedido, avisa a equipe por e-mail,
 * recusa campos inválidos em português, ignora robôs (honeypot), limita 5 por hora por IP e não guarda IP.
 * Dados fictícios.
 */
class PropostaTest extends TestCase
{
    use RefreshDatabase;

    private const IP = '10.1.2.3';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        RateLimiter::clear('proposta:'.hash_hmac('sha256', self::IP, (string) config('app.key')));
        config(['acervium.proposta_email' => 'comercial@acervium.exemplo.com.br']);
    }

    /** @return array<string, string> */
    private function pedido(array $extra = []): array
    {
        return array_merge([
            'nome' => 'Maria Teste', 'cargo' => 'Secretária de Administração', 'orgao' => 'Prefeitura de Exemplo',
            'uf' => 'MA', 'email' => 'maria.teste@prefeitura.exemplo.gov.br', 'whatsapp' => '(98) 99999-0000',
            'tamanho' => '100_500', 'mensagem' => 'Temos cerca de 300 caixas no arquivo.', 'consentimento' => '1', 'pagina_web' => '',
            // Página aberta há 10 segundos (armadilha de tempo: pessoa, não robô).
            'carregado_em' => \App\Support\ArmadilhaTempo::carimbo(time() - 10),
        ], $extra);
    }

    private function enviarJson(array $dados, string $ip = self::IP)
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/proposta', $dados);
    }

    public function test_envio_valido_grava_avisa_a_equipe_e_confirma(): void
    {
        $this->enviarJson($this->pedido())->assertOk()->assertExactJson(['mensagem' => 'Pedido enviado. Respondemos em até 2 dias úteis.']);

        $pedido = PedidoProposta::query()->sole();
        $this->assertSame('Prefeitura de Exemplo', $pedido->orgao);
        $this->assertSame('100 a 500 caixas', $pedido->rotuloTamanho());
        $this->assertNotNull($pedido->consentimento_em);
        $this->assertNotNull($pedido->email_enviado_em);

        Mail::assertSent(NovoPedidoProposta::class, function (NovoPedidoProposta $mail) use ($pedido) {
            $texto = $mail->render();

            return $mail->hasTo('comercial@acervium.exemplo.com.br')
                && $mail->hasReplyTo('maria.teste@prefeitura.exemplo.gov.br')
                && $mail->pedido->is($pedido)
                && str_contains($texto, 'Prefeitura de Exemplo (MA)')
                && str_contains($texto, '100 a 500 caixas');
        });
    }

    public function test_sem_proposta_email_o_pedido_fica_no_banco(): void
    {
        config(['acervium.proposta_email' => null]);

        $this->enviarJson($this->pedido())->assertOk();

        $this->assertNull(PedidoProposta::query()->sole()->email_enviado_em);
        Mail::assertNothingSent();
    }

    public function test_campos_invalidos_voltam_em_portugues_sem_gravar(): void
    {
        $resposta = $this->enviarJson($this->pedido([
            'nome' => '', 'orgao' => '', 'email' => 'nao-e-email', 'uf' => 'XX', 'tamanho' => 'enorme',
            'whatsapp' => 'liga pra mim', 'mensagem' => str_repeat('a', 2001), 'consentimento' => '',
        ]))->assertStatus(422);

        $resposta->assertJsonPath('mensagem', 'Confira os campos destacados.');
        $erros = $resposta->json('erros');
        $this->assertSame(['nome', 'orgao', 'uf', 'email', 'whatsapp', 'tamanho', 'mensagem', 'consentimento'], array_keys($erros));
        $this->assertSame('Preencha o nome.', $erros['nome'][0]);
        $this->assertSame('Escolha uma opção da lista.', $erros['uf'][0]);
        $this->assertSame('A mensagem pode ter até 2000 caracteres.', $erros['mensagem'][0]);
        $this->assertStringStartsWith('Para enviarmos a proposta', $erros['consentimento'][0]);
        $this->assertSame(0, PedidoProposta::query()->count());
        Mail::assertNothingSent();
    }

    public function test_sem_js_volta_para_o_contato_com_confirmacao_ou_erros(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => self::IP])->post('/proposta', $this->pedido())
            ->assertRedirect(url('/').'#contato')->assertSessionHas('proposta_enviada');
        $this->get('/')->assertSee('Pedido enviado. Respondemos em até 2 dias úteis.')->assertSee('data-tipo="ok"', false);

        $this->withServerVariables(['REMOTE_ADDR' => self::IP])->post('/proposta', $this->pedido(['email' => 'errado', 'consentimento' => '']))
            ->assertRedirect(url('/').'#contato')->assertSessionHasErrors(['email', 'consentimento'], null, 'proposta');
        $html = $this->get('/')->getContent();
        $this->assertStringContainsString('aria-invalid="true" aria-describedby="erro-email"', $html);
        $this->assertStringContainsString('value="Maria Teste"', $html, 'O que a pessoa digitou volta preenchido.');
        $this->assertSame(1, PedidoProposta::query()->count());
    }

    public function test_robo_que_preenche_a_armadilha_ve_sucesso_mas_nada_e_gravado(): void
    {
        $this->enviarJson($this->pedido(['pagina_web' => 'https://spam.exemplo']))->assertOk()->assertJsonPath('mensagem', PropostaController::CONFIRMACAO);

        $this->assertSame(0, PedidoProposta::query()->count());
        Mail::assertNothingSent();
    }

    public function test_limite_de_cinco_pedidos_por_hora_por_ip(): void
    {
        $this->enviarJson($this->pedido(['email' => 'errado']))->assertStatus(422); // erro de digitação não conta

        for ($i = 1; $i <= 5; $i++) {
            $this->enviarJson($this->pedido(['nome' => 'Pessoa '.$i]))->assertOk();
        }
        $this->enviarJson($this->pedido(['nome' => 'Pessoa 6']))->assertStatus(429)
            ->assertJsonPath('mensagem', fn (string $m) => str_starts_with($m, 'Recebemos muitos pedidos deste endereço na última hora.'));
        $this->assertSame(5, PedidoProposta::query()->count());

        // Outro endereço não é afetado; e uma hora depois o primeiro volta a enviar.
        $this->enviarJson($this->pedido(['nome' => 'Outra prefeitura']), '10.9.9.9')->assertOk();
        $this->travel(61)->minutes();
        $this->enviarJson($this->pedido(['nome' => 'Pessoa 7']))->assertOk();
        $this->assertSame(7, PedidoProposta::query()->count());
    }

    public function test_nenhum_ip_e_gravado_no_banco(): void
    {
        $this->enviarJson($this->pedido())->assertOk();

        $this->assertEmpty(array_filter(Schema::getColumnListing('pedidos_proposta'), fn (string $c) => str_contains($c, 'ip')));
        $linha = json_encode(DB::table('pedidos_proposta')->first());
        $this->assertStringNotContainsString(self::IP, $linha);
        if (Schema::hasTable('cache')) {
            $this->assertSame(0, DB::table('cache')->where('key', 'like', '%'.self::IP.'%')->count(), 'Nem a chave do limite leva o IP em claro.');
        }
    }

    public function test_formulario_do_site_aponta_para_proposta_com_csrf_e_consentimento(): void
    {
        $html = $this->get('/')->getContent();

        $this->assertStringContainsString('action="'.route('proposta.enviar').'"', $html);
        $this->assertMatchesRegularExpression('/<input type="hidden" name="_token" value="[^"]+"/', $html);
        $this->assertStringContainsString('name="pagina_web" tabindex="-1"', $html);
        $this->assertStringContainsString('href="'.route('privacidade').'#pedidos-de-proposta"', $html);
        $this->assertStringContainsString('id="cform-status" role="status" aria-live="polite"', $html);
        $this->assertStringNotContainsString('mailto:', $html);
        $this->get('/privacidade')->assertSee('id="pedidos-de-proposta"', false)->assertSee('RASCUNHO');
    }

    public function test_armadilha_de_tempo_robo_rapido_sem_carimbo_ou_forjado_nao_grava(): void
    {
        $agora = time();
        $forjado = ($agora - 60).'.'.str_repeat('a', 64);
        $alterado = preg_replace('/^\d+/', (string) ($agora - 600), \App\Support\ArmadilhaTempo::carimbo($agora - 1));

        foreach (['rápido demais' => \App\Support\ArmadilhaTempo::carimbo($agora - 1), 'sem carimbo' => null, 'forjado' => $forjado, 'hora trocada' => $alterado] as $caso => $carimbo) {
            $dados = $this->pedido(['carregado_em' => $carimbo]);
            if ($carimbo === null) {
                unset($dados['carregado_em']);
            }
            $this->enviarJson($dados)->assertOk()->assertJsonPath('mensagem', PropostaController::CONFIRMACAO);
            $this->assertSame(0, PedidoProposta::query()->count(), $caso);
        }
        Mail::assertNothingSent();

        // Pessoa de verdade (página aberta há 3 s ou mais) grava normalmente.
        $this->enviarJson($this->pedido(['carregado_em' => \App\Support\ArmadilhaTempo::carimbo($agora - 3)]), '10.7.7.7')->assertOk();
        $this->assertSame(1, PedidoProposta::query()->count());
    }

    public function test_limite_geral_de_pedidos_por_dia_vale_para_todos_os_ips(): void
    {
        config(['acervium.proposta_limite_diario' => 2]);
        RateLimiter::clear('proposta:dia');

        $this->enviarJson($this->pedido(['nome' => 'Um']), '10.0.0.1')->assertOk();
        $this->enviarJson($this->pedido(['nome' => 'Dois']), '10.0.0.2')->assertOk();
        $this->enviarJson($this->pedido(['nome' => 'Três']), '10.0.0.3')->assertStatus(429)
            ->assertJsonPath('mensagem', 'Recebemos muitos pedidos hoje. Tente de novo amanhã ou escreva para contato@acervium.com.br.');
        $this->assertSame(2, PedidoProposta::query()->count());
        RateLimiter::clear('proposta:dia');
    }

    public function test_formulario_leva_o_carimbo_da_armadilha_de_tempo(): void
    {
        $html = $this->get('/')->getContent();
        $this->assertMatchesRegularExpression('/<input type="hidden" name="carregado_em" value="(\d+\.[0-9a-f]{64})">/', $html);
        preg_match('/name="carregado_em" value="([^"]+)"/', $html, $m);
        $this->assertSame(0, \App\Support\ArmadilhaTempo::segundosDesde($m[1]) <= 1 ? 0 : 1, 'Carimbo válido, da hora em que a página abriu.');
    }
}
