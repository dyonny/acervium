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

    public function test_busca_nas_folhas_aponta_a_folha_e_abre_o_leitor_nela_com_o_termo(): void
    {
        $resposta = $this->como($this->usuario('gestora'))->get(route('acervo.busca', ['q' => 'disciplinar']))
            ->assertOk()->assertViewIs('acervo-busca')
            ->assertSee('Processo 0077/2012, volume 1, fl. 1')
            ->assertSee('Portaria de instauração')
            ->assertSee('<mark>disciplinar.</mark>', false)
            ->assertSee('Sigiloso')
            ->assertSee(e(route('leitor', ['PA-0077-2012', 'volume' => 1, 'folha' => 1, 'termo' => 'disciplinar'])), false);
        $this->assertStringContainsString('aria-current="page">Busca nas folhas', $resposta->getContent());

        $registro = Auditoria::query()->where('acao', 'busca.folhas')->sole();
        $this->assertSame('acervo', $registro->detalhes['tela']);
        $this->assertSame(120, $registro->detalhes['total']);
    }

    public function test_busca_nas_folhas_so_mostra_o_que_o_perfil_pode_abrir(): void
    {
        $this->como($this->usuario('consulta', 'SEFIN'))->get(route('acervo.busca', ['q' => 'disciplinar']))
            ->assertOk()->assertSee('Nenhuma folha com')->assertDontSee('0077/2012');
    }

    public function test_busca_nas_folhas_sem_termo_so_mostra_o_formulario_e_mascara_numeros_na_auditoria(): void
    {
        $gestora = $this->usuario('gestora');
        $this->como($gestora)->get(route('acervo.busca'))->assertOk()->assertSee('O que você procura?')->assertDontSee('Nenhuma folha');
        $this->assertSame(0, Auditoria::query()->where('acao', 'busca.folhas')->count());

        $this->como($gestora)->get(route('acervo.busca', ['q' => 'matrícula 0000']))->assertOk();
        $this->assertSame('matrícula ####', Auditoria::query()->where('acao', 'busca.folhas')->sole()->detalhes['termo']);
    }

    public function test_busca_nas_folhas_recusa_secretaria_de_outro_orgao(): void
    {
        $outro = \App\Models\Orgao::query()->create(['nome' => 'Câmara Municipal de Teste', 'sigla' => 'CMT', 'uf' => 'MA', 'tipo' => 'camara']);
        $fundo = Fundo::query()->create(['orgao_id' => $outro->id, 'sigla' => 'CMT', 'nome' => 'Câmara', 'nome_curto' => 'Câmara']);

        $this->como($this->usuario('gestora'))->get(route('acervo.busca', ['q' => 'obra', 'fundo' => $fundo->id]))
            ->assertSessionHasErrors('fundo');
    }

    public function test_trecho_fica_em_volta_do_termo_e_destaca_sem_acento(): void
    {
        $texto = implode(' ', array_fill(0, 60, 'palavra')).' Contrato da LICITAÇÃO nº 12 '.implode(' ', array_fill(0, 60, 'fim'));
        $trecho = \App\Busca\Trecho::recortar($texto, ['licitacao']);

        $this->assertStringStartsWith('… ', $trecho);
        $this->assertStringEndsWith(' …', $trecho);
        $this->assertStringContainsString('LICITAÇÃO', $trecho);
        $marcadas = array_column(array_filter(\App\Busca\Trecho::partes($trecho, ['licitacao']), fn ($p) => $p[1]), 0);
        $this->assertSame(['LICITAÇÃO'], array_values($marcadas));
        $this->assertSame($trecho, implode('', array_column(\App\Busca\Trecho::partes($trecho, ['licitacao']), 0)), 'As partes juntas refazem o trecho.');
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
