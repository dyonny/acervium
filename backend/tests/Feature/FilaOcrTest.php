<?php

namespace Tests\Feature;

use App\Exceptions\RegraArquivistica;
use App\Models\Auditoria;
use App\Models\Pagina;
use App\Servicos\Ocr\FilaOcr;
use App\Servicos\Ocr\FilaOcrMemoria;
use App\Servicos\Ocr\ServicoOcr;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AcervoDeDemonstracao;
use Tests\TestCase;

/**
 * Fila de OCR entre o Laravel e o worker Python (seção 7, passo 7; seção 8). O teste faz o papel do worker:
 * lê o pedido, devolve o texto por página, e o comando acervium:ocr-resultados grava nas páginas.
 */
class FilaOcrTest extends TestCase
{
    use AcervoDeDemonstracao;
    use RefreshDatabase;

    private FilaOcrMemoria $fila;

    protected function setUp(): void
    {
        parent::setUp();
        $this->semearAcervo();
        $this->fila = $this->app->make(FilaOcr::class);
    }

    public function test_pedido_leva_volume_entrada_saida_e_portugues(): void
    {
        $volume = $this->dossie('PA-0458-2019')->volumes->first();
        $volume->update(['caminho_objeto' => 'bruto/PA-0458-2019/volume-1.pdf']);

        $pedido = $this->app->make(ServicoOcr::class)->solicitar($volume);

        $this->assertSame($pedido, $this->fila->pedidos[0]);
        $this->assertSame(1, $pedido['versao']);
        $this->assertSame('por', $pedido['idioma']);
        $this->assertSame($volume->id, $pedido['volume_id']);
        $this->assertStringEndsWith('volume-'.$volume->id.'-pdfa.pdf', $pedido['saida']);
    }

    public function test_resultado_do_worker_vai_para_as_paginas_com_motor_e_idioma(): void
    {
        $volume = $this->dossie('PA-0458-2019')->volumes->first();
        $this->fila->resultados[] = [
            'versao' => 1, 'volume_id' => $volume->id, 'ok' => true, 'motor' => 'OCRmyPDF 16.4 + tesseract 5.3', 'idioma' => 'por',
            'processado_em' => '2026-11-26T10:00:00+00:00',
            'paginas' => [['ordem_no_pdf' => 1, 'texto' => 'Requerimento de alvará', 'confianca' => 0.97], ['ordem_no_pdf' => 2, 'texto' => 'Segunda folha', 'confianca' => null]],
        ];

        $this->artisan('acervium:ocr-resultados')->expectsOutputToContain('1 resultado(s)')->assertSuccessful();

        $primeira = Pagina::query()->where('volume_id', $volume->id)->where('ordem_no_pdf', 1)->first();
        $this->assertSame('Requerimento de alvará', $primeira->texto_ocr);
        $this->assertSame(0.97, $primeira->confianca_ocr);
        $this->assertNull(Pagina::query()->where('volume_id', $volume->id)->where('ordem_no_pdf', 2)->value('confianca_ocr'));
        $volume->refresh();
        $this->assertSame('OCRmyPDF 16.4 + tesseract 5.3', $volume->ocr_motor);
        $this->assertSame('por', $volume->ocr_idioma);
        $this->assertSame(1, Auditoria::query()->where('acao', 'ocr.resultado')->count());
    }

    public function test_falha_do_worker_fica_na_auditoria_sem_mexer_nas_paginas(): void
    {
        $volume = $this->dossie('PA-0458-2019')->volumes->first();
        $antes = Pagina::query()->where('volume_id', $volume->id)->pluck('texto_ocr', 'id')->all();

        $this->app->make(ServicoOcr::class)->registrar(['versao' => 1, 'volume_id' => $volume->id, 'ok' => false, 'erro' => 'PDF corrompido']);

        $this->assertSame($antes, Pagina::query()->where('volume_id', $volume->id)->pluck('texto_ocr', 'id')->all());
        $this->assertSame('PDF corrompido', Auditoria::query()->where('acao', 'ocr.resultado')->first()->detalhes['erro']);
    }

    public function test_volume_certificado_nao_recebe_ocr_novo(): void
    {
        $certificado = $this->dossie('PA-0123-2014')->volumes->first();

        $this->expectException(RegraArquivistica::class);
        $this->app->make(ServicoOcr::class)->registrar(['versao' => 1, 'volume_id' => $certificado->id, 'ok' => true, 'paginas' => [['ordem_no_pdf' => 1, 'texto' => 'adulterado']]]);
    }
}
