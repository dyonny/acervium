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
        $this->assertStringContainsString("script-src 'self';", $resposta->headers->get('Content-Security-Policy'));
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

        $this->actingAs($usuario)->get('/')->assertOk()->assertViewIs('explorar');
    }

    public function test_area_restrita_continua_mandando_o_visitante_ao_login(): void
    {
        $this->get('/auditoria')->assertRedirect('/entrar?motivo=sessao');
        $this->getJson('/')->assertUnauthorized();
    }
}
