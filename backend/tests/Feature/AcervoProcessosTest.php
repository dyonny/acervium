<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Fundo;
use App\Models\User;
use App\Support\SegundoFator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AcervoDeDemonstracao;
use Tests\TestCase;

/** Acervo › Processos: lista dos dossiês que o perfil pode abrir, com filtros, situação e link para o leitor. */
class AcervoProcessosTest extends TestCase
{
    use AcervoDeDemonstracao;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->semearAcervo();
    }

    private function como(User $u): self
    {
        return $this->actingAs($u)->withSession([SegundoFator::SESSAO => ['id' => $u->id, 'em' => time()]]);
    }

    public function test_lista_processos_com_situacao_e_link_para_o_leitor(): void
    {
        $this->como($this->usuario('gestora'))->get(route('acervo.processos'))->assertOk()->assertViewIs('acervo-processos')
            ->assertSee('Processo 0123/2014')->assertSee('Reforma da Escola Municipal Dom Pedro II')
            ->assertSee(route('leitor', 'PA-0123-2014'), false)
            ->assertSee('Certificado')->assertSee('Em andamento')
            ->assertSee(route('inicio'), false);
        $this->assertSame(1, Auditoria::query()->where('acao', 'dossies.listado')->count());
    }

    public function test_filtros_por_texto_secretaria_ano_e_situacao(): void
    {
        $gestora = $this->usuario('gestora');
        $this->como($gestora)->get('/acervo/processos?q=merenda')->assertOk()->assertSee('Processo 0310/2017')->assertDontSee('Processo 0123/2014');
        $this->como($gestora)->get('/acervo/processos?ano=2019')->assertOk()->assertSee('Processo 0458/2019')->assertDontSee('Processo 0310/2017');
        $this->como($gestora)->get('/acervo/processos?situacao=aguardando')->assertOk()->assertSee('Processo 0458/2019')->assertDontSee('Processo 0123/2014');
        $this->como($gestora)->get('/acervo/processos?situacao=certificado')->assertOk()->assertSee('Processo 0123/2014')->assertDontSee('Processo 0458/2019');

        $semect = Fundo::query()->where('sigla', 'SEMECT')->value('id');
        $this->como($gestora)->get('/acervo/processos?fundo='.$semect)->assertOk()->assertSee('Processo 0123/2014')->assertDontSee('Processo 0310/2017');
        $this->como($gestora)->get('/acervo/processos?q=nada-disso-existe')->assertOk()->assertSee('Nenhum processo com esses filtros');
        $this->como($gestora)->get('/acervo/processos?situacao=qualquer')->assertSessionHasErrors('situacao');
    }

    public function test_perfil_sem_acesso_ao_sigiloso_nao_o_ve_na_lista(): void
    {
        $this->como($this->usuario('gestora'))->get(route('acervo.processos'))->assertSee('Processo 0077/2012');
        $this->como($this->usuario('consulta'))->get(route('acervo.processos'))->assertOk()->assertDontSee('Processo 0077/2012')->assertDontSee('PA-0077-2012');
    }

    public function test_explorador_traz_os_volumes_que_o_perfil_pode_abrir(): void
    {
        $html = $this->como($this->usuario('gestora'))->get('/')->assertOk()->assertViewIs('acervo')
            ->assertSee('aria-current="page">Documentos', false)->assertSee('Tela cheia')
            ->assertSee(route('acervo.processos'), false)->getContent();
        $dados = $this->dadosDoExplorador($html);
        $this->assertContains('PA-0123-2014', array_column($dados['itens'], 'c'));
        $this->assertContains('PA-0077-2012', array_column($dados['itens'], 'c'));
        $item = collect($dados['itens'])->firstWhere('c', 'PA-0123-2014');
        $this->assertSame(route('leitor', ['PA-0123-2014', 'volume' => $item['v']]), $item['u']);
        $this->assertSame(1, Auditoria::query()->where('acao', 'acervo.explorado')->count());

        // Consulta não lê sigiloso: o volume nem chega à página.
        $html = $this->como($this->usuario('consulta'))->get('/')->assertOk()->getContent();
        $this->assertNotContains('PA-0077-2012', array_column($this->dadosDoExplorador($html)['itens'], 'c'));
        $this->assertStringNotContainsString('PA-0077-2012', $html);
    }

    public function test_endereco_antigo_da_aba_documentos_volta_ao_explorador(): void
    {
        $this->como($this->usuario('gestora'))->get('/acervo/documentos')->assertRedirect('/');
    }

    private function dadosDoExplorador(string $html): array
    {
        $this->assertSame(1, preg_match('#<script type="application/json" id="acervo-dados">(.*?)</script>#s', $html, $m));

        return json_decode($m[1], true, flags: JSON_THROW_ON_ERROR);
    }
}
