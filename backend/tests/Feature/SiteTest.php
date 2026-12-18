<?php

namespace Tests\Feature;

use App\Models\Orgao;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Site público (landing) em "/": o visitante vê a página de venda; o servidor conectado continua no Acervo.
 * A landing não consulta o acervo (a busca dela é de demonstração, no próprio JS) e respeita a CSP estrita.
 */
class SiteTest extends TestCase
{
    use RefreshDatabase;

    public function test_visitante_ve_o_site_com_secoes_meta_tags_e_botao_entrar(): void
    {
        $html = $this->get('/')->assertOk()->assertViewIs('site.home')->getContent();

        foreach (['como-funciona', 'organizacao', 'seguranca-juridica', 'contratacao', 'perguntas', 'contato'] as $ancora) {
            $this->assertStringContainsString('id="'.$ancora.'"', $html);
            $this->assertStringContainsString('href="#'.$ancora.'"', $html);
        }
        $this->assertStringContainsString('<h1>O arquivo da prefeitura, encontrado em segundos.</h1>', $html);
        $this->assertStringContainsString('<link rel="canonical" href="https://acervium.com.br/">', $html);
        $this->assertStringContainsString('<meta property="og:image" content="https://acervium.com.br/img/acervium-og.png">', $html);
        $this->assertStringContainsString('<meta property="og:image:width" content="1200">', $html);
        $this->assertStringContainsString('<meta property="og:image:height" content="630">', $html);
        $this->assertMatchesRegularExpression('#<a class="btn btn-ghost" href="[^"]*/entrar">Entrar</a>#', $html);
        $this->assertStringContainsString('contato@acervium.com.br', $html, 'O "@" do e-mail não pode virar diretiva Blade.');
        $this->assertFileExists(public_path('img/acervium-og.png'));
    }

    public function test_site_nao_tem_estilo_nem_script_inline_e_recebe_a_csp_estrita(): void
    {
        $resposta = $this->get('/');
        $html = $resposta->getContent();

        $this->assertStringNotContainsString('style=', $html);
        $this->assertStringNotContainsString('<style', $html);
        $this->assertDoesNotMatchRegularExpression('/<script(?![^>]*\ssrc=)/', $html, 'Todo script vem de arquivo.');
        $this->assertDoesNotMatchRegularExpression('/\son[a-z]+="/', $html, 'Sem atributos de evento (onclick, onsubmit).');
        $this->assertStringNotContainsString('fonts.googleapis.com', $html);
        $this->assertStringNotContainsString('base64', $html);
        $csp = $resposta->headers->get('Content-Security-Policy');
        // Sem aceite no aviso de cookies: só scripts do próprio site, nada inline e nada de terceiros.
        $this->assertStringContainsString("script-src 'self';", $csp);
        $this->assertStringNotContainsString('unsafe-inline', $csp);
    }

    public function test_estatisticas_so_para_quem_aceitou_no_aviso_de_cookies(): void
    {
        foreach (['/', '/privacidade', '/apresentacao', '/termos-lai', '/transparencia'] as $pagina) {
            // Sem escolha ou com recusa: CSP estrita e no-transform (a Cloudflare não injeta o script).
            foreach ([null, 'nao'] as $escolha) {
                $resposta = ($escolha ? $this->withUnencryptedCookie('acervium_estatisticas', $escolha) : $this)->get($pagina)->assertOk();
                $this->assertStringNotContainsString('cloudflareinsights', $resposta->headers->get('Content-Security-Policy'), $pagina);
                $this->assertStringContainsString('no-transform', $resposta->headers->get('Cache-Control'), $pagina);
                $this->flushSession();
                $this->defaultCookies = [];
                $this->unencryptedCookies = [];
            }
            // Aceitou: a CSP aceita o script e o envio das estatísticas.
            $resposta = $this->withUnencryptedCookie('acervium_estatisticas', 'sim')->get($pagina)->assertOk();
            $csp = $resposta->headers->get('Content-Security-Policy');
            $this->assertStringContainsString("script-src 'self' https://static.cloudflareinsights.com;", $csp, $pagina);
            $this->assertStringContainsString("connect-src 'self' https://cloudflareinsights.com;", $csp, $pagina);
            $this->assertStringNotContainsString('no-transform', $resposta->headers->get('Cache-Control'), $pagina);
            $this->unencryptedCookies = [];
        }
    }

    public function test_aviso_de_cookies_nas_paginas_publicas_e_declaracao_na_privacidade(): void
    {
        foreach (['/', '/privacidade', '/transparencia'] as $pagina) {
            $html = $this->get($pagina)->assertOk()->getContent();
            $this->assertStringContainsString('id="aviso-cookies"', $html, $pagina);
            foreach (['Gerenciar cookies', 'Rejeitar cookies', 'Aceitar cookies'] as $botao) {
                $this->assertStringContainsString($botao.'</button>', $html, $pagina);
            }
            $this->assertStringContainsString('href="'.route('privacidade').'#cookies">Declaração de Cookies</a>', $html, $pagina);
            $this->assertStringContainsString('js/cookies.js', $html, $pagina);
        }
        $this->get('/entrar')->assertOk()->assertDontSee('id="aviso-cookies"', false); // login sem aviso (sem estatísticas)
        $this->get('/pagina-que-nao-existe')->assertNotFound()->assertDontSee('id="aviso-cookies"', false);

        $declaracao = $this->get('/privacidade')->getContent();
        $this->assertStringContainsString('id="cookies"', $declaracao);
        foreach (['acervium-session', 'XSRF-TOKEN', 'acervium_estatisticas'] as $cookie) {
            $this->assertStringContainsString('<strong>'.$cookie.'</strong>', $declaracao);
        }
        $this->assertStringContainsString('data-cookies="abrir"', $declaracao, 'Dá para mudar a escolha depois.');
    }

    public function test_logomarca_do_login_leva_de_volta_ao_site(): void
    {
        $html = $this->get('/entrar')->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '#<a class="entrada-logo-link" href="'.preg_quote(route('inicio'), '#').'">\s*<img class="entrada-logo"[^>]*alt="Acervium: voltar à página inicial"#u',
            $html
        );
        $this->get(route('inicio'))->assertOk()->assertViewIs('site.home'); // o visitante cai no site
    }

    public function test_login_e_telas_de_quem_esta_conectado_ficam_sem_terceiros(): void
    {
        $login = $this->get('/entrar')->assertOk();
        $this->assertStringNotContainsString('cloudflareinsights', $login->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('no-transform', $login->headers->get('Cache-Control'), 'A Cloudflare não injeta script no login.');

        $orgao = Orgao::create(['nome' => 'Prefeitura de Teste', 'sigla' => 'TST', 'uf' => 'MA']);
        $usuario = User::create([
            'name' => 'Servidora', 'email' => 'servidora.csp@teste.exemplo.gov.br', 'password' => 'senha-de-teste-123',
            'orgao_id' => $orgao->id, 'perfil' => 'consulta', 'fundo_id' => null, 'ativo' => true,
        ]);
        foreach (['/', '/privacidade'] as $pagina) {
            // Mesmo quem aceitou as estatísticas antes de entrar fica sem terceiros nas telas do sistema.
            $resposta = $this->actingAs($usuario)->withUnencryptedCookie('acervium_estatisticas', 'sim')->get($pagina)->assertOk();
            $this->assertStringNotContainsString('cloudflareinsights', $resposta->headers->get('Content-Security-Policy'), $pagina);
            $this->assertStringContainsString('no-transform', $resposta->headers->get('Cache-Control'), $pagina);
        }
    }

    public function test_site_nao_consulta_o_acervo(): void
    {
        DB::enableQueryLog();
        $this->get('/')->assertOk();
        $consultas = implode("\n", array_column(DB::getQueryLog(), 'query'));

        $this->assertDoesNotMatchRegularExpression('/\b(documentos|dossies|volumes|paginas|fundos|orgaos)\b/', $consultas);
    }

    public function test_servidor_conectado_continua_vendo_o_acervo_em_inicio(): void
    {
        $orgao = Orgao::create(['nome' => 'Prefeitura de Teste', 'sigla' => 'TST', 'uf' => 'MA']);
        $usuario = User::create([
            'name' => 'Servidora', 'email' => 'servidora.site@teste.exemplo.gov.br', 'password' => 'senha-de-teste-123',
            'orgao_id' => $orgao->id, 'perfil' => 'consulta', 'fundo_id' => null, 'ativo' => true,
        ]);

        $this->actingAs($usuario)->get('/')->assertOk()->assertViewIs('acervo-processos');
    }

    public function test_area_restrita_continua_mandando_o_visitante_ao_login(): void
    {
        $this->get('/auditoria')->assertRedirect('/entrar?motivo=sessao');
        $this->getJson('/')->assertUnauthorized();
    }
}
