<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Classe;
use App\Models\Dossie;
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
 * "Enviar documentos": PDF pelo navegador vira dossiê + volume com os metadados do Decreto, o arquivo fica pelo
 * SHA-256, o OCR é pedido; o resultado cria as páginas e as folhas lidas; depois a gestão certifica.
 */
class CapturaWebTest extends TestCase
{
    use AcervoDeDemonstracao;
    use RefreshDatabase;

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

    private function pdf(string $conteudo = 'um'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('escaneado.pdf', "%PDF-1.4\n% documento {$conteudo}\n%%EOF\n");
    }

    private function dados(array $extra = []): array
    {
        return array_merge([
            'fundo_id' => Fundo::query()->where('orgao_id', $this->ros->id)->value('id'),
            'classe_id' => Classe::query()->where('orgao_id', $this->ros->id)->value('id'),
            'natureza' => 'processo', 'numero' => '0777/2015', 'ano' => 2015, 'interessado' => 'Fulano de Teste',
            'assunto' => 'Pedido de alvará de teste', 'sigilo' => 'restrito', 'tipo_documental' => 'Requerimento',
            'data_producao' => '2015', 'folhas' => 2, 'pdf' => $this->pdf(),
        ], $extra);
    }

    public function test_operador_ve_a_tela_e_o_menu(): void
    {
        $this->como($this->usuario('operador'))->get('/enviar')->assertOk()->assertSee('Novo documento')->assertSee('Enviar documentos');
    }

    public function test_consulta_nao_envia(): void
    {
        $this->como($this->usuario('consulta'))->get('/enviar')->assertForbidden();
    }

    public function test_envio_cria_dossie_volume_com_metadados_guarda_o_pdf_e_pede_o_ocr(): void
    {
        $operador = $this->usuario('operador');

        $this->como($operador)->post('/enviar/dossie', $this->dados())->assertRedirect(route('captura'))->assertSessionHasNoErrors();

        $dossie = Dossie::query()->where('orgao_id', $this->ros->id)->where('codigo', 'PA-0777-2015')->firstOrFail();
        $volume = $dossie->volumes()->firstOrFail();
        $this->assertSame(1, $volume->numero_volume);
        $this->assertSame(2, $volume->folhas_declaradas);
        $this->assertSame('capturado', $volume->status);
        Storage::disk('local')->assertExists($volume->caminho_objeto);
        $this->assertStringStartsWith('entrada/web/'.$this->ros->id.'/', $volume->caminho_objeto);
        $this->assertSame(['hash_sha256'], array_keys(array_intersect_key(Volume::METADADOS_DECRETO, array_flip($volume->metadadosVazios()))), 'Só o hash fica para a certificação.');
        $this->assertSame($operador->name, $volume->meta_responsavel_digitalizacao);
        $this->assertSame($volume->id, $this->app->make(FilaOcr::class)->pedidos[0]['volume_id']);
        $this->assertSame(1, Auditoria::query()->where('acao', 'captura.enviado')->count());
    }

    public function test_mesmo_pdf_nao_entra_duas_vezes_e_numero_repetido_pede_novo_volume(): void
    {
        $u = $this->usuario('operador');
        $this->como($u)->post('/enviar/dossie', $this->dados());

        $this->como($u)->post('/enviar/dossie', $this->dados(['numero' => '9999/2015']))->assertSessionHasErrors('pdf');
        $this->como($u)->post('/enviar/dossie', $this->dados(['pdf' => $this->pdf('outro')]))->assertSessionHasErrors('pdf');
        $this->assertSame(1, Dossie::query()->where('codigo', 'PA-0777-2015')->count());
    }

    public function test_arquivo_que_nao_e_pdf_e_recusado(): void
    {
        $falso = UploadedFile::fake()->createWithContent('falso.pdf', 'isto não é pdf');

        $this->como($this->usuario('operador'))->post('/enviar/dossie', $this->dados(['pdf' => $falso]))->assertSessionHasErrors('pdf');
        $this->assertFalse(Dossie::query()->where('codigo', 'PA-0777-2015')->exists());
    }

    public function test_novo_volume_continua_as_folhas_e_repete_os_metadados(): void
    {
        $u = $this->usuario('operador');
        $this->como($u)->post('/enviar/dossie', $this->dados());

        $this->como($u)->post('/enviar/volume', ['dossie' => 'pa-0777-2015', 'folhas' => 3, 'pdf' => $this->pdf('dois')])->assertSessionHasNoErrors();

        $v2 = Dossie::query()->where('codigo', 'PA-0777-2015')->firstOrFail()->volumes()->where('numero_volume', 2)->firstOrFail();
        $this->assertSame(3, $v2->folha_inicial);
        $this->assertSame(5, $v2->folha_final);
        $this->assertSame('Requerimento', $v2->meta_tipo_documental);
    }

    public function test_resultado_do_ocr_cria_as_paginas_e_a_gestao_certifica(): void
    {
        $this->como($this->usuario('operador'))->post('/enviar/dossie', $this->dados());
        $volume = Volume::query()->whereHas('dossie', fn ($q) => $q->where('codigo', 'PA-0777-2015'))->firstOrFail();
        $fila = $this->app->make(FilaOcr::class);
        $saida = $fila->pedidos[0]['saida'];
        Storage::disk('local')->put($saida, "%PDF-1.7 pdfa de teste\n");
        $fila->resultados[] = (new AssinaturaOcr((string) config('acervium.ocr.chave')))->assinarResultado([
            'versao' => 1, 'volume_id' => $volume->id, 'ok' => true, 'motor' => 'teste', 'idioma' => 'por', 'saida' => $saida,
            'processado_em' => '2026-12-18T10:00:00+00:00',
            'paginas' => [['ordem_no_pdf' => 1, 'texto' => 'Primeira folha', 'confianca' => null], ['ordem_no_pdf' => 2, 'texto' => 'Segunda folha', 'confianca' => null]],
        ]);
        $this->artisan('acervium:ocr-resultados')->assertSuccessful();

        $volume->refresh();
        $this->assertSame('em_conferencia', $volume->status);
        $this->assertSame(2, $volume->folhas_lidas);
        $this->assertSame('Segunda folha', Pagina::query()->where('volume_id', $volume->id)->where('ordem_no_pdf', 2)->value('texto_ocr'));

        $this->como($this->usuario('operador'))->post(route('captura.certificar', $volume))->assertForbidden();
        $this->como($this->usuario('gestora'))->post(route('captura.certificar', $volume))->assertRedirect(route('captura'))->assertSessionHasNoErrors();
        $this->assertSame('certificado', $volume->refresh()->status);
    }

    public function test_volume_de_outro_orgao_nao_e_certificado_por_aqui(): void
    {
        $outro = Orgao::query()->create(['nome' => 'Outro órgão', 'sigla' => 'OUT', 'uf' => 'MA', 'tipo' => 'camara']);
        $gestoraDeFora = User::factory()->create(['perfil' => 'gestora', 'orgao_id' => $outro->id, 'ativo' => true]);
        $this->como($this->usuario('operador'))->post('/enviar/dossie', $this->dados());
        $volume = Volume::query()->firstWhere('caminho_objeto', 'like', 'entrada/web/%');

        $this->como($gestoraDeFora)->post(route('captura.certificar', $volume))->assertNotFound();
    }
}
