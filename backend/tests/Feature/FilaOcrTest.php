<?php

namespace Tests\Feature;

use App\Exceptions\RegraArquivistica;
use App\Models\Auditoria;
use App\Models\Pagina;
use App\Models\Volume;
use App\Servicos\Ocr\AssinaturaOcr;
use App\Servicos\Ocr\FilaOcr;
use App\Servicos\Ocr\FilaOcrMemoria;
use App\Servicos\Ocr\ServicoOcr;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AcervoDeDemonstracao;
use Tests\TestCase;

/**
 * Fila de OCR entre o Laravel e o worker Python (seção 7, passo 7; seção 8). O teste faz o papel do worker:
 * lê o pedido, devolve o texto por página assinado, e o comando acervium:ocr-resultados grava nas páginas.
 * Também cobre os achados da revisão de segurança: só resultado assinado e de pedido feito por este servidor.
 */
class FilaOcrTest extends TestCase
{
    use AcervoDeDemonstracao;
    use RefreshDatabase;

    private FilaOcrMemoria $fila;

    private ServicoOcr $ocr;

    private AssinaturaOcr $assinatura;

    protected function setUp(): void
    {
        parent::setUp();
        $this->semearAcervo();
        $this->fila = $this->app->make(FilaOcr::class);
        $this->ocr = $this->app->make(ServicoOcr::class);
        $this->assinatura = new AssinaturaOcr((string) config('acervium.ocr.chave'));
    }

    private function volumePedido(): Volume
    {
        $volume = $this->dossie('PA-0458-2019')->volumes->first();
        $volume->update(['caminho_objeto' => 'bruto/PA-0458-2019/volume-1.pdf']);
        $this->ocr->solicitar($volume->refresh());

        return $volume;
    }

    private function resultado(Volume $volume, array $extra = []): array
    {
        return $this->assinatura->assinarResultado(array_merge([
            'versao' => 1, 'volume_id' => $volume->id, 'ok' => true, 'motor' => 'OCRmyPDF 16.4 + tesseract 5.3', 'idioma' => 'por',
            'saida' => $this->fila->pedidos[0]['saida'] ?? null,
            'processado_em' => '2026-11-26T10:00:00+00:00',
            'paginas' => [['ordem_no_pdf' => 1, 'texto' => 'Requerimento de alvará', 'confianca' => 0.97], ['ordem_no_pdf' => 2, 'texto' => 'Segunda folha', 'confianca' => null]],
        ], $extra));
    }

    public function test_pedido_assinado_leva_volume_entrada_saida_e_portugues(): void
    {
        $volume = $this->volumePedido();
        $pedido = $this->fila->pedidos[0];

        $this->assertSame(1, $pedido['versao']);
        $this->assertSame('por', $pedido['idioma']);
        $this->assertSame($volume->id, $pedido['volume_id']);
        $this->assertStringEndsWith('volume-'.$volume->id.'-pdfa.pdf', $pedido['saida']);
        $this->assertSame(64, strlen($pedido['assinatura']));
    }

    public function test_resultado_do_worker_vai_para_as_paginas_com_motor_e_idioma(): void
    {
        $volume = $this->volumePedido();
        $this->fila->resultados[] = $this->resultado($volume);

        $this->artisan('acervium:ocr-resultados')->expectsOutputToContain('1 resultado(s)')->assertSuccessful();

        $primeira = Pagina::query()->where('volume_id', $volume->id)->where('ordem_no_pdf', 1)->first();
        $this->assertSame('Requerimento de alvará', $primeira->texto_ocr);
        $this->assertSame(0.97, $primeira->confianca_ocr);
        $this->assertNull(Pagina::query()->where('volume_id', $volume->id)->where('ordem_no_pdf', 2)->value('confianca_ocr'));
        $volume->refresh();
        $this->assertSame('OCRmyPDF 16.4 + tesseract 5.3', $volume->ocr_motor);
        $this->assertSame('por', $volume->ocr_idioma);
        $this->assertSame($this->fila->pedidos[0]['saida'], $volume->caminho_pdfa, 'O PDF/A gerado pelo OCR é o que será certificado.');
    }

    public function test_resultado_sem_assinatura_ou_sem_pedido_e_recusado_sem_mexer_nas_paginas(): void
    {
        $volume = $this->volumePedido();
        $antes = Pagina::query()->where('volume_id', $volume->id)->pluck('texto_ocr', 'id')->all();

        $forjado = $this->resultado($volume, ['paginas' => [['ordem_no_pdf' => 1, 'texto' => 'texto injetado']]]);
        $forjado['paginas'][0]['texto'] = 'outro texto'; // assinatura não confere mais
        $this->fila->resultados[] = $forjado;
        $outroVolume = $this->dossie('PA-0512-2020')->volumes->first(); // nenhum pedido foi feito para ele
        $this->fila->resultados[] = $this->resultado($outroVolume);

        $this->artisan('acervium:ocr-resultados')->assertSuccessful();

        $this->assertSame($antes, Pagina::query()->where('volume_id', $volume->id)->pluck('texto_ocr', 'id')->all());
        $erros = Auditoria::query()->where('acao', 'ocr.resultado')->get()->pluck('detalhes.erro')->all();
        $this->assertContains('Resultado recusado: Resultado de OCR sem assinatura válida.', $erros);
        $this->assertContains('Resultado recusado: Resultado de OCR sem pedido em andamento para este volume.', $erros);
    }

    public function test_falha_do_worker_fica_na_auditoria_sem_mexer_nas_paginas(): void
    {
        $volume = $this->volumePedido();
        $antes = Pagina::query()->where('volume_id', $volume->id)->pluck('texto_ocr', 'id')->all();

        $this->ocr->registrar($this->assinatura->assinarResultado(['versao' => 1, 'volume_id' => $volume->id, 'ok' => false, 'erro' => 'PDF corrompido']));

        $this->assertSame($antes, Pagina::query()->where('volume_id', $volume->id)->pluck('texto_ocr', 'id')->all());
        $this->assertSame('PDF corrompido', Auditoria::query()->where('acao', 'ocr.resultado')->first()->detalhes['erro']);
    }

    public function test_volume_certificado_nao_recebe_ocr_novo(): void
    {
        $certificado = $this->dossie('PA-0123-2014')->volumes->first();
        try {
            $this->ocr->solicitar($certificado);
            $this->fail('Pediu OCR de volume certificado.');
        } catch (RegraArquivistica) {
            $this->assertSame([], $this->fila->pedidos);
        }

        \Illuminate\Support\Facades\Cache::put('acervium:ocr:pendente:'.$certificado->id, true);
        $this->expectException(RegraArquivistica::class);
        $this->ocr->registrar($this->resultado($certificado, ['paginas' => [['ordem_no_pdf' => 1, 'texto' => 'adulterado']]]));
    }
}
