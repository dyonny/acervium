<?php

namespace Tests\Feature;

use App\Models\Captura;
use App\Models\Classe;
use App\Models\Fundo;
use App\Models\Orgao;
use App\Models\Pagina;
use App\Models\User;
use App\Models\Volume;
use App\Servicos\Ocr\AssinaturaOcr;
use App\Servicos\Ocr\FilaOcr;
use App\Support\SegundoFator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\AcervoDeDemonstracao;
use Tests\TestCase;

/**
 * Digitalização: escanear primeiro (só o PDF), o OCR lê e sugere os campos, a conferência cria o volume já com
 * as páginas e o texto, e a certificação segue a mesma regra das folhas.
 */
class DigitalizacaoTest extends TestCase
{
    use AcervoDeDemonstracao;
    use RefreshDatabase;

    private const CAPA = "PREFEITURA MUNICIPAL DE ROSÁRIO\nPROCESSO Nº 0456/2016\nInteressado: Maria das Dores Silva\nAssunto: Pedido de alvará de funcionamento\nRosário, 12 de março de 2016\nCPF 123.456.789-09\nRequerimento";

    private Orgao $ros;

    protected function setUp(): void
    {
        parent::setUp();
        $this->semearAcervo();
        Storage::fake('local');
        $this->ros = Orgao::query()->where('sigla', 'ROS')->firstOrFail();
    }

    private function como(User $u): self
    {
        return $this->actingAs($u)->withSession([SegundoFator::SESSAO => ['id' => $u->id, 'em' => time()]]);
    }

    private function pdf(string $conteudo = 'um', string $nome = 'escaneado.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nome, "%PDF-1.4\n% documento {$conteudo}\n%%EOF\n");
    }

    /** Simula o worker devolvendo o texto das páginas para o último pedido feito. */
    private function ocrDevolve(array $textos, bool $ok = true, array $extra = []): void
    {
        $fila = $this->app->make(FilaOcr::class);
        $pedido = end($fila->pedidos);
        Storage::disk('local')->put($pedido['saida'], "%PDF-1.7 pdfa de teste\n");
        $paginas = [];
        foreach (array_values($textos) as $i => $t) {
            $paginas[] = ['ordem_no_pdf' => $i + 1, 'texto' => $t, 'confianca' => 0.9];
        }
        $fila->resultados[] = (new AssinaturaOcr((string) config('acervium.ocr.chave')))->assinarResultado($ok
            ? ['versao' => 1, 'volume_id' => $pedido['volume_id'], 'ok' => true, 'motor' => 'teste', 'idioma' => 'por', 'saida' => $pedido['saida'],
                'processado_em' => '2026-12-18T10:00:00+00:00', 'paginas' => $paginas] + $extra
            : ['versao' => 1, 'volume_id' => $pedido['volume_id'], 'ok' => false, 'erro' => 'PDF corrompido']);
        $this->artisan('acervium:ocr-resultados')->assertSuccessful();
    }

    /** @return array<string, mixed> */
    private function campos(array $extra = []): array
    {
        return array_merge([
            'fundo_id' => Fundo::query()->where('orgao_id', $this->ros->id)->value('id'),
            'classe_id' => Classe::query()->where('orgao_id', $this->ros->id)->value('id'),
            'natureza' => 'processo', 'numero' => '0456/2016', 'ano' => 2016, 'interessado' => 'Maria das Dores Silva',
            'assunto' => 'Pedido de alvará de funcionamento', 'sigilo' => 'restrito', 'tipo_documental' => 'Requerimento',
            'data_producao' => '12/03/2016', 'folhas' => 2,
        ], $extra);
    }

    public function test_operador_ve_as_telas_e_consulta_nao(): void
    {
        $u = $this->usuario('operador');
        $this->como($u)->get('/digitalizacao')->assertOk()->assertSee('Arraste os PDFs escaneados')->assertSee('Para conferir')->assertSee('Conferência');
        $this->como($u)->get('/digitalizacao/conferencia')->assertOk()->assertSee('Nada para conferir');
        $this->como($this->usuario('consulta'))->get('/digitalizacao')->assertForbidden();
    }

    public function test_envio_so_do_pdf_entra_na_fila_e_pede_o_ocr(): void
    {
        $u = $this->usuario('operador');
        $this->como($u)->post('/digitalizacao', ['pdfs' => [$this->pdf('a', 'proc-a.pdf'), $this->pdf('b', 'proc-b.pdf')]])
            ->assertRedirect(route('digitalizacao'))->assertSessionHasNoErrors();

        $this->assertSame(2, Captura::query()->where('status', 'na_fila')->count());
        $c = Captura::query()->where('arquivo', 'proc-a.pdf')->firstOrFail();
        Storage::disk('local')->assertExists($c->caminho);
        $this->assertSame('captura-'.$c->id, $this->app->make(FilaOcr::class)->pedidos[0]['volume_id']);
        $this->assertSame(0, Volume::query()->where('caminho_objeto', $c->caminho)->count(), 'o volume só nasce na conferência');
    }

    public function test_mesmo_pdf_nao_entra_duas_vezes_e_o_json_diz_o_motivo(): void
    {
        $u = $this->usuario('operador');
        $this->como($u)->post('/digitalizacao', ['pdfs' => [$this->pdf('x')]]);
        $r = $this->como($u)->postJson('/digitalizacao', ['pdfs' => [$this->pdf('x', 'de-novo.pdf')]])->assertStatus(422);
        $this->assertStringContainsString('não é preciso enviar de novo', $r->json('erros.0'));
        $this->assertSame(1, Captura::query()->count());
    }

    public function test_arquivo_que_nao_e_pdf_e_recusado(): void
    {
        $falso = UploadedFile::fake()->createWithContent('falso.pdf', 'isto não é pdf');
        $this->como($this->usuario('operador'))->post('/digitalizacao', ['pdfs' => [$falso]])->assertSessionHasErrors();
        $this->assertSame(0, Captura::query()->count());
    }

    public function test_ocr_sugere_os_campos_e_a_conferencia_cria_o_volume_com_as_paginas(): void
    {
        $u = $this->usuario('operador');
        $this->como($u)->post('/digitalizacao', ['pdfs' => [$this->pdf()]]);
        $this->ocrDevolve([self::CAPA, 'Despacho: de acordo.']);

        $c = Captura::query()->firstOrFail();
        $this->assertSame('para_conferir', $c->status);
        $this->assertSame('0456/2016', $c->sugestao('numero'));
        $this->assertSame(2016, $c->sugestao('ano'));
        $this->assertSame('Maria das Dores Silva', $c->sugestao('interessado'));
        $this->assertSame('Pedido de alvará de funcionamento', $c->sugestao('assunto'));
        $this->assertSame('12/03/2016', $c->sugestao('data_producao'));
        $this->assertTrue($c->sugestao('contem_dado_pessoal'));
        $this->assertSame(2, $c->sugestao('folhas'));

        $this->como($u)->get(route('digitalizacao.conferencia', $c))->assertOk()
            ->assertSee('value="0456/2016"', false)->assertSee('lido no documento')->assertSee(route('digitalizacao.pdf', $c));
        $this->como($u)->get(route('digitalizacao.pdf', $c))->assertOk()->assertHeader('X-Frame-Options', 'SAMEORIGIN');

        $this->como($u)->post(route('digitalizacao.conferir', $c), $this->campos(['contem_dado_pessoal' => '1']))
            ->assertRedirect(route('digitalizacao.conferencia'))->assertSessionHasNoErrors();

        $c->refresh();
        $this->assertSame('conferido', $c->status);
        $volume = Volume::query()->findOrFail($c->volume_id);
        $this->assertSame('PA-0456-2016', $volume->dossie->codigo);
        $this->assertSame('em_conferencia', $volume->status);
        $this->assertSame(2, $volume->folhas_lidas);
        $this->assertSame($c->caminho, $volume->caminho_objeto);
        $this->assertNotNull($volume->caminho_pdfa);
        $this->assertSame('Despacho: de acordo.', Pagina::query()->where('volume_id', $volume->id)->where('ordem_no_pdf', 2)->value('texto_ocr'));
        $this->assertTrue($volume->contagemLiberada());

        $this->como($this->usuario('gestora'))->post(route('captura.certificar', $volume), ['voltar' => 'digitalizacao'])
            ->assertRedirect(route('digitalizacao'))->assertSessionHasNoErrors();
        $this->assertSame('certificado', $volume->refresh()->status);
    }

    public function test_campo_obrigatorio_vazio_volta_sem_criar_volume(): void
    {
        $u = $this->usuario('operador');
        $this->como($u)->post('/digitalizacao', ['pdfs' => [$this->pdf()]]);
        $this->ocrDevolve(['texto sem nada útil']);
        $c = Captura::query()->firstOrFail();

        $this->como($u)->from(route('digitalizacao.conferencia', $c))
            ->post(route('digitalizacao.conferir', $c), ['folhas' => 1, 'natureza' => 'processo', 'sigilo' => 'restrito'])
            ->assertRedirect(route('digitalizacao.conferencia', $c))->assertSessionHasErrors(['fundo_id', 'assunto']);
        $this->assertSame('para_conferir', $c->refresh()->status);
    }

    public function test_volume_novo_em_dossie_existente_pela_conferencia(): void
    {
        $u = $this->usuario('operador');
        $this->como($u)->post('/digitalizacao', ['pdfs' => [$this->pdf('v1')]]);
        $this->ocrDevolve([self::CAPA]);
        $c1 = Captura::query()->firstOrFail();
        $this->como($u)->post(route('digitalizacao.conferir', $c1), $this->campos(['folhas' => 1]))->assertSessionHasNoErrors();

        $this->como($u)->post('/digitalizacao', ['pdfs' => [$this->pdf('v2')]]);
        $this->ocrDevolve(['continuação', 'mais uma']);
        $c2 = Captura::query()->where('status', 'para_conferir')->firstOrFail();
        $this->como($u)->post(route('digitalizacao.conferir', $c2), ['dossie' => 'pa-0456-2016', 'folhas' => 2])->assertSessionHasNoErrors();

        $v2 = Volume::query()->findOrFail($c2->refresh()->volume_id);
        $this->assertSame(2, $v2->numero_volume);
        $this->assertSame(2, $v2->folha_inicial);
        $this->assertSame('Requerimento', $v2->meta_tipo_documental);
    }

    public function test_ocr_que_falha_pode_ser_pedido_de_novo_ou_descartado(): void
    {
        $u = $this->usuario('operador');
        $this->como($u)->post('/digitalizacao', ['pdfs' => [$this->pdf()]]);
        $this->ocrDevolve([], false);
        $c = Captura::query()->firstOrFail();
        $this->assertSame('ocr_falhou', $c->status);
        $this->como($u)->get('/digitalizacao')->assertSee('PDF corrompido')->assertSee('Tentar o OCR de novo');

        $this->como($u)->post(route('digitalizacao.ocr', $c))->assertRedirect(route('digitalizacao'));
        $this->assertSame('na_fila', $c->refresh()->status);
        $this->assertCount(2, $this->app->make(FilaOcr::class)->pedidos);

        $this->como($u)->from('/digitalizacao')->post(route('digitalizacao.descartar', $c))->assertRedirect('/digitalizacao');
        $this->assertSame(0, Captura::query()->count());
        Storage::disk('local')->assertMissing($c->caminho);
    }

    public function test_pdf_nato_digital_pode_ser_arquivado_sem_certificar_e_certificado_depois(): void
    {
        $u = $this->usuario('operador');
        $this->como($u)->post('/digitalizacao', ['pdfs' => [$this->pdf()]]);
        $this->ocrDevolve([self::CAPA, 'Despacho: de acordo.'], true, ['nato_digital' => true]);
        $c = Captura::query()->firstOrFail();
        $this->assertTrue($c->sugestao('nato_digital'));
        $this->como($u)->get(route('digitalizacao.conferencia', $c))->assertSee('Este PDF nasceu digital');
        $this->como($u)->post(route('digitalizacao.conferir', $c), $this->campos())->assertSessionHasNoErrors();
        $volume = Volume::query()->findOrFail($c->refresh()->volume_id);
        $this->assertTrue($volume->nato_digital);

        $gestora = $this->usuario('gestora');
        $this->como($gestora)->get('/digitalizacao')->assertSee('Arquivar sem certificar')->assertSee('Nasceu digital: a certificação pode ser dispensada');
        $this->como($u)->post(route('captura.sem_certificacao', $volume), ['motivo' => 'nato_digital'])->assertForbidden();
        $this->como($gestora)->post(route('captura.sem_certificacao', $volume), ['motivo' => 'inventado'])->assertSessionHasErrors('motivo');

        $this->como($gestora)->post(route('captura.sem_certificacao', $volume), ['motivo' => 'nato_digital', 'observacao' => 'Comunicado publicado no site', 'voltar' => 'digitalizacao'])
            ->assertRedirect(route('digitalizacao'))->assertSessionHasNoErrors();
        $volume->refresh();
        $this->assertSame('sem_certificacao', $volume->status);
        $this->assertSame($gestora->id, $volume->arquivado_por);
        $this->assertSame('Comunicado publicado no site', $volume->observacao_sem_certificacao);
        $this->assertSame(1, \App\Models\Auditoria::query()->where('acao', 'volume.sem_certificacao')->count());
        $this->como($gestora)->get('/digitalizacao')->assertSee('Sem certificação: nasceu digital')->assertSee('Certificar agora');

        // Mudou de ideia: ainda dá para certificar.
        $this->como($gestora)->post(route('captura.certificar', $volume), ['voltar' => 'digitalizacao'])->assertSessionHasNoErrors();
        $this->assertSame('certificado', $volume->refresh()->status);
    }

    public function test_volume_sem_ocr_pronto_nao_e_arquivado_sem_certificar(): void
    {
        $this->como($this->usuario('operador'))->post('/enviar/dossie', [
            'fundo_id' => Fundo::query()->where('orgao_id', $this->ros->id)->value('id'), 'classe_id' => Classe::query()->where('orgao_id', $this->ros->id)->value('id'),
            'natureza' => 'processo', 'numero' => '0999/2016', 'ano' => 2016, 'assunto' => 'Teste', 'sigilo' => 'restrito',
            'tipo_documental' => 'Ofício', 'data_producao' => '2016', 'folhas' => 1, 'pdf' => $this->pdf('manual'),
        ]);
        $volume = Volume::query()->where('status', 'capturado')->firstOrFail();
        $this->como($this->usuario('gestora'))->post(route('captura.sem_certificacao', $volume), ['motivo' => 'so_consulta'])
            ->assertSessionHasErrors('certificacao');
        $this->assertSame('capturado', $volume->refresh()->status);
    }

    public function test_arquivo_de_outro_orgao_nao_aparece_nem_abre(): void
    {
        $this->como($this->usuario('operador'))->post('/digitalizacao', ['pdfs' => [$this->pdf()]]);
        $c = Captura::query()->firstOrFail();
        $outro = Orgao::query()->create(['nome' => 'Outro órgão', 'sigla' => 'OUT', 'uf' => 'MA', 'tipo' => 'camara']);
        $deFora = User::factory()->create(['perfil' => 'gestora', 'orgao_id' => $outro->id, 'ativo' => true]);

        $this->como($deFora)->get(route('digitalizacao.pdf', $c))->assertNotFound();
        $this->como($deFora)->post(route('digitalizacao.descartar', $c))->assertNotFound();
        $this->como($deFora)->get('/digitalizacao')->assertDontSee('escaneado.pdf');
    }
}
