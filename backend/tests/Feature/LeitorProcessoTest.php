<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Orgao;
use App\Models\Pagina;
use App\Models\User;
use App\Models\Volume;
use App\Support\SegundoFator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\AcervoDeDemonstracao;
use Tests\TestCase;

/** Leitor do processo: estrutura, visor com o PDF, texto do OCR por folha e a mesma regra de acesso da API. */
class LeitorProcessoTest extends TestCase
{
    use AcervoDeDemonstracao;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->semearAcervo();
        Storage::fake('local');
    }

    private function como(User $u): self
    {
        return $this->actingAs($u)->withSession([SegundoFator::SESSAO => ['id' => $u->id, 'em' => time()]]);
    }

    public function test_leitor_mostra_estrutura_pecas_metadados_e_o_pdf(): void
    {
        Storage::disk('local')->put('acervo/PA-0123-2014/volume-1.pdf', "%PDF-1.7 teste\n");
        $gestora = $this->usuario('gestora');

        $this->como($gestora)->get(route('leitor', 'PA-0123-2014'))->assertOk()
            ->assertSee('Processo 0123/2014')->assertSee('Reforma da Escola Municipal Dom Pedro II')
            ->assertSee('Volume 2')->assertSee('Requerimento da secretaria')
            ->assertSee('Metadados (Decreto 10.278)')->assertSee('Tela cheia')
            ->assertSee(route('leitor.pdf', ['PA-0123-2014', 1]).'#page=1', false);
        $this->assertSame(1, Auditoria::query()->where('acao', 'dossie.visualizado')->where('alvo', 'dossie:PA-0123-2014')->count());

        $this->como($gestora)->get(route('leitor.pdf', ['PA-0123-2014', 1]))->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame(1, Auditoria::query()->where('acao', 'volume.pdf_aberto')->count());
    }

    public function test_folha_pedida_e_texto_da_pagina(): void
    {
        $gestora = $this->usuario('gestora');
        $volume = Volume::query()->whereHas('dossie', fn ($q) => $q->where('codigo', 'PA-0123-2014'))->where('numero_volume', 1)->firstOrFail();
        $pagina = Pagina::query()->where('volume_id', $volume->id)->whereNotNull('ordem_no_pdf')->orderBy('ordem_no_pdf')->skip(2)->firstOrFail();
        Pagina::query()->whereKey($pagina->id)->toBase()->update(['texto_ocr' => 'Requerimento de reforma da escola']);

        $this->como($gestora)->get(route('leitor', ['PA-0123-2014', 'volume' => 1, 'folha' => $pagina->numero_folha, 'termo' => 'reforma']))->assertOk()
            ->assertSee('data-termo="reforma"', false);
        $this->como($gestora)->getJson(route('leitor.texto', ['PA-0123-2014', 1, $pagina->ordem_no_pdf]))->assertOk()
            ->assertJsonPath('texto', 'Requerimento de reforma da escola');
    }

    public function test_sem_acesso_ou_de_outro_orgao_recebe_404(): void
    {
        // Consulta não lê processo sigiloso: mesma resposta de um inexistente.
        $this->como($this->usuario('consulta'))->get(route('leitor', 'PA-0077-2012'))->assertNotFound();
        $this->como($this->usuario('consulta'))->get(route('leitor.pdf', ['PA-0077-2012', 1]))->assertNotFound();
        $this->como($this->usuario('gestora'))->get(route('leitor', 'PA-9999-2099'))->assertNotFound();
        $this->assertGreaterThanOrEqual(1, Auditoria::query()->where('acao', 'dossie.negado')->where('alvo', 'dossie:PA-0077-2012')->count());

        $outro = Orgao::query()->create(['nome' => 'Outro órgão', 'sigla' => 'OUT', 'uf' => 'MA', 'tipo' => 'camara']);
        $deFora = User::factory()->create(['perfil' => 'gestora', 'orgao_id' => $outro->id, 'ativo' => true]);
        $this->como($deFora)->get(route('leitor', 'PA-0123-2014'))->assertNotFound();
        $this->como($deFora)->getJson(route('leitor.texto', ['PA-0123-2014', 1, 1]))->assertNotFound();
    }

    public function test_volume_sem_pdf_no_disco_avisa_em_vez_de_quebrar(): void
    {
        $this->como($this->usuario('gestora'))->get(route('leitor', 'PA-0458-2019'))->assertOk()
            ->assertSee('O PDF deste volume ainda não está disponível');
    }
}
