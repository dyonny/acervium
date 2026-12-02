<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Ajustes de segurança para produção (análise de segurança de 1º/12/2026). Um teste por ajuste.
 */
class SegurancaProducaoTest extends TestCase
{
    use RefreshDatabase;

    public function test_nao_ha_rotas_publicas_de_storage(): void
    {
        $this->assertFalse(Route::has('storage.local'), 'GET storage/{path} não deve existir.');
        $this->assertFalse(Route::has('storage.local.upload'), 'PUT storage/{path} não deve existir.');
        $this->get('/storage/qualquer.pdf')->assertNotFound();
        $this->put('/storage/qualquer.pdf', ['x' => 1])->assertStatus(404);
    }

    private function usuarioDeOrgao(): \App\Models\User
    {
        $orgao = \App\Models\Orgao::query()->create(['nome' => 'Prefeitura de Teste', 'sigla' => 'TST', 'uf' => 'MA']);

        return \App\Models\User::query()->create([
            'name' => 'Admin de teste', 'email' => 'admin.seguranca@teste.exemplo.gov.br', 'password' => 'senha-antiga-123',
            'orgao_id' => $orgao->id, 'perfil' => 'admin', 'fundo_id' => null, 'ativo' => true,
        ]);
    }

    public function test_trocar_a_senha_derruba_as_outras_sessoes_abertas(): void
    {
        $usuario = $this->usuarioDeOrgao();
        $this->actingAs($usuario)->get('/auditoria')->assertOk();
        $this->get('/auditoria')->assertOk(); // sem troca de senha, a sessão segue normal

        // A senha muda em outro aparelho (ex.: redefinição pelo link do e-mail).
        $usuario->forceFill(['password' => 'senha-nova-456'])->save();

        $this->get('/auditoria')->assertRedirect('/entrar?motivo=sessao');
        $this->assertGuest();
    }

    public function test_prototipo_desligado_some_e_responde_404_com_csp_estrita(): void
    {
        $gestora = $this->usuarioDeOrgao();
        $gestora->update(['perfil' => 'gestora']);
        config(['acervium.prototipo' => false]);

        foreach (['/prototipo', '/prototipo/assets/favicon-32.png', '/assets/acervium-simbolo.png'] as $rota) {
            $this->actingAs($gestora)->get($rota)->assertNotFound();
        }
        $csp = $this->actingAs($gestora)->get('/prototipo')->headers->get('Content-Security-Policy');
        $this->assertStringNotContainsString('unsafe-inline', $csp, 'Desligado, nem a CSP frouxa vale.');
        $this->assertFalse(\App\Support\Menu::permite($gestora, 'prototipo'));
        $this->actingAs($gestora)->get('/auditoria')->assertOk()->assertDontSee('href="'.url('/prototipo').'"', false);
    }

    public function test_prototipo_ligado_continua_como_antes(): void
    {
        $gestora = $this->usuarioDeOrgao();
        $gestora->update(['perfil' => 'gestora']);
        config(['acervium.prototipo' => true]);

        $this->assertTrue(\App\Support\Menu::permite($gestora, 'prototipo'));
        $resposta = $this->actingAs($gestora)->get('/prototipo')->assertOk();
        $this->assertStringContainsString("'unsafe-inline'", $resposta->headers->get('Content-Security-Policy'));
        $this->get('/prototipo/assets/favicon-32.png')->assertOk();
    }

    /** @return array<string, string> */
    private function pedidoProposta(string $nome): array
    {
        return ['nome' => $nome, 'orgao' => 'Prefeitura de Exemplo', 'email' => 'teste@prefeitura.exemplo.gov.br',
            'tamanho' => 'nao_sei', 'consentimento' => '1'];
    }

    private function viaProxy(string $cliente, string $proxy = '10.0.0.5')
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $proxy])
            ->withHeaders(['X-Forwarded-For' => $cliente, 'X-Forwarded-Proto' => 'https', 'X-Forwarded-Port' => '443']);
    }

    /** Define a variável nos três lugares que o env() do Laravel lê ($_SERVER e $_ENV vêm antes do getenv). */
    private function definirEnv(string $nome, ?string $valor): void
    {
        if ($valor === null) {
            putenv($nome);
            unset($_SERVER[$nome], $_ENV[$nome]);

            return;
        }
        putenv($nome.'='.$valor);
        $_SERVER[$nome] = $_ENV[$nome] = $valor;
    }

    public function test_lista_de_proxies_vem_do_env_trusted_proxies(): void
    {
        $original = $_SERVER['TRUSTED_PROXIES'] ?? $_ENV['TRUSTED_PROXIES'] ?? (getenv('TRUSTED_PROXIES') === false ? null : getenv('TRUSTED_PROXIES'));
        try {
            $this->definirEnv('TRUSTED_PROXIES', '10.0.0.5,10.0.0.0/8');
            $this->assertSame('10.0.0.5,10.0.0.0/8', (require config_path('trustedproxy.php'))['proxies']);
            $this->definirEnv('TRUSTED_PROXIES', '');
            $this->assertNull((require config_path('trustedproxy.php'))['proxies'], 'Vazio: nenhum proxy confiável.');
        } finally {
            $this->definirEnv('TRUSTED_PROXIES', $original);
        }
        $this->assertNull(config('trustedproxy.proxies'), 'Nos testes (TRUSTED_PROXIES vazio ou ausente), nenhum proxy é confiável.');
    }

    public function test_sem_proxy_configurado_ninguem_forja_o_ip_pelo_cabecalho(): void
    {
        config(['trustedproxy.proxies' => null]);

        // Cada envio diz ser de um IP diferente, mas o limite conta o IP real da conexão.
        for ($i = 1; $i <= 5; $i++) {
            $this->viaProxy("203.0.113.$i")->postJson('/proposta', $this->pedidoProposta("Pessoa $i"))->assertOk();
        }
        $this->viaProxy('203.0.113.99')->postJson('/proposta', $this->pedidoProposta('Pessoa 6'))->assertStatus(429);
        $this->viaProxy('203.0.113.1')->get('/')->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_com_proxy_configurado_cada_cliente_tem_o_seu_limite_e_o_https_vale(): void
    {
        config(['trustedproxy.proxies' => '10.0.0.5']);

        // Atrás do proxy, dois órgãos diferentes não dividem o limite de 5 pedidos por hora.
        for ($i = 1; $i <= 5; $i++) {
            $this->viaProxy('203.0.113.10')->postJson('/proposta', $this->pedidoProposta("Órgão A $i"))->assertOk();
        }
        $this->viaProxy('203.0.113.10')->postJson('/proposta', $this->pedidoProposta('Órgão A 6'))->assertStatus(429);
        $this->viaProxy('198.51.100.20')->postJson('/proposta', $this->pedidoProposta('Órgão B 1'))->assertOk();

        // O proxy termina o HTTPS: o Laravel reconhece e manda o HSTS.
        $this->viaProxy('198.51.100.20')->get('/')->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');

        // Conexão direta de outro endereço não ganha a confiança do proxy: X-Forwarded-* ignorados.
        // (URL com http:// explícito: o cliente de teste reaproveita o esquema https do pedido anterior.)
        $this->viaProxy('203.0.113.77', proxy: '192.0.2.50')->get('http://localhost/')->assertHeaderMissing('Strict-Transport-Security');
        $this->assertSame('192.0.2.50', request()->ip());
    }

    public function test_cada_limite_de_tentativas_tem_contagem_propria(): void
    {
        // Toda rota com limite numérico (throttle:N,M) precisa do prefixo (throttle:N,M,nome); senão divide a contagem.
        $semPrefixo = [];
        foreach (Route::getRoutes() as $rota) {
            foreach ($rota->gatherMiddleware() as $m) {
                if (is_string($m) && preg_match('/^throttle:\d+,\d+$/', $m)) {
                    $semPrefixo[] = $rota->uri().' ('.$m.')';
                }
            }
        }
        $this->assertSame([], $semPrefixo, 'Rotas com limite sem contagem própria.');

        // O código do autenticador (muitos logins pelo mesmo IP de uma prefeitura) não gasta a cota do "esqueci a senha".
        for ($i = 0; $i < 12; $i++) {
            $this->post('/entrar/codigo', ['codigo' => '000000'])->assertRedirect(); // sem login pendente: volta ao login
        }
        $this->post('/esqueci-senha', ['email' => 'alguem@teste.exemplo.gov.br'])->assertRedirect()->assertSessionHas('status');
    }
}
