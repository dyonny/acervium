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
        $this->como($this->usuario('gestora'))->get('/')->assertOk()->assertViewIs('acervo-processos')
            ->assertSee('Processo 0123/2014')->assertSee('Reforma da Escola Municipal Dom Pedro II')
            ->assertSee(route('leitor', 'PA-0123-2014'), false)
            ->assertSee('Certificado')->assertSee('Em andamento')
            ->assertSee(route('acervo.documentos'), false);
        $this->assertSame(1, Auditoria::query()->where('acao', 'dossies.listado')->count());
    }

    public function test_filtros_por_texto_secretaria_ano_e_situacao(): void
    {
        $gestora = $this->usuario('gestora');
        $this->como($gestora)->get('/?q=merenda')->assertOk()->assertSee('Processo 0310/2017')->assertDontSee('Processo 0123/2014');
        $this->como($gestora)->get('/?ano=2019')->assertOk()->assertSee('Processo 0458/2019')->assertDontSee('Processo 0310/2017');
        $this->como($gestora)->get('/?situacao=aguardando')->assertOk()->assertSee('Processo 0458/2019')->assertDontSee('Processo 0123/2014');
        $this->como($gestora)->get('/?situacao=certificado')->assertOk()->assertSee('Processo 0123/2014')->assertDontSee('Processo 0458/2019');

        $semect = Fundo::query()->where('sigla', 'SEMECT')->value('id');
        $this->como($gestora)->get('/?fundo='.$semect)->assertOk()->assertSee('Processo 0123/2014')->assertDontSee('Processo 0310/2017');
        $this->como($gestora)->get('/?q=nada-disso-existe')->assertOk()->assertSee('Nenhum processo com esses filtros');
        $this->como($gestora)->get('/?situacao=qualquer')->assertSessionHasErrors('situacao');
    }

    public function test_perfil_sem_acesso_ao_sigiloso_nao_o_ve_na_lista(): void
    {
        $this->como($this->usuario('gestora'))->get('/')->assertSee('Processo 0077/2012');
        $this->como($this->usuario('consulta'))->get('/')->assertOk()->assertDontSee('Processo 0077/2012')->assertDontSee('PA-0077-2012');
    }

    public function test_aba_documentos_mantem_o_explorador_anterior(): void
    {
        $this->como($this->usuario('gestora'))->get(route('acervo.documentos'))->assertOk()->assertViewIs('explorar')
            ->assertSee('aria-current="page">Documentos', false);
    }
}
