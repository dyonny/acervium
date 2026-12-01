<?php

namespace Tests\Feature;

use App\Models\Amostragem;
use App\Models\Auditoria;
use App\Models\Lote;
use App\Models\Pagina;
use App\Servicos\Captura\ConferenciaAmostral;
use App\Servicos\Captura\ControleImagem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AcervoDeDemonstracao;
use Tests\TestCase;

/**
 * Seção 13, itens 2 e 3: controle automático de imagem antes da conferência (padrões do Decreto 10.278,
 * Anexo I) e conferência por amostragem estatística em lote de alta confiança.
 */
class CapturaGestaoTest extends TestCase
{
    use AcervoDeDemonstracao;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->semearAcervo();
    }

    public function test_controle_de_imagem_aplica_o_anexo_i_por_perfil(): void
    {
        $c = new ControleImagem;

        $this->assertSame('ok', $c->avaliar(['dpi' => 300, 'inclinacao' => 0.5, 'tinta' => 0.08, 'largura_px' => 2480, 'altura_px' => 3508], 'txt-pb')['situacao']);
        $baixa = $c->avaliar(['dpi' => 200, 'inclinacao' => 0], 'txt-pb');
        $this->assertSame('reprovada', $baixa['situacao']);
        $this->assertStringContainsString('abaixo do mínimo de 300 dpi', $baixa['motivos'][0]);
        $this->assertSame('reprovada', $c->avaliar(['dpi' => 300], 'planta')['situacao'], 'Planta exige 600 dpi.');
        $this->assertSame('alerta', $c->avaliar(['dpi' => 300, 'inclinacao' => 3.2], 'txt-pb')['situacao']);
        $this->assertSame('reprovada', $c->avaliar(['dpi' => 300, 'inclinacao' => -7], 'txt-pb')['situacao']);
        $this->assertSame('alerta', $c->avaliar(['dpi' => 300, 'tinta' => 0.0005], 'txt-pb')['situacao'], 'Página quase em branco.');
        $this->assertSame('alerta', $c->avaliar(['dpi' => 300, 'largura_px' => 1200, 'altura_px' => 3508], 'txt-pb')['situacao'], 'Imagem cortada.');
    }

    public function test_volume_com_pagina_reprovada_nao_segue_para_a_conferencia(): void
    {
        $medidas = [1 => ['dpi' => 300, 'inclinacao' => 0.4, 'dhash' => 'a1b2c3d4e5f60718'], 2 => ['dpi' => 150], 3 => ['dpi' => 300, 'inclinacao' => 3]];

        $r = $this->actingAs($this->usuario('gestora'))
            ->postJson('/api/dossies/PA-0458-2019/volumes/1/controle-imagem', ['medidas' => $medidas])->assertOk()->json();

        $this->assertSame(['ok' => 1, 'alerta' => 1, 'reprovada' => 1, 'libera_conferencia' => false], $r);
        $volumeId = $this->dossie('PA-0458-2019')->volumes->first()->id;
        $p2 = Pagina::query()->where('volume_id', $volumeId)->where('ordem_no_pdf', 2)->first();
        $this->assertSame('reprovada', $p2->controle_imagem);
        $this->assertSame(150, $p2->dpi);
        $this->assertSame('a1b2c3d4e5f60718', Pagina::query()->where('volume_id', $volumeId)->where('ordem_no_pdf', 1)->value('dhash'));
        $this->assertSame(1, Auditoria::query()->where('acao', 'imagem.controle')->count());

        // Volume certificado não passa de novo; operador e consulta não podem.
        $this->actingAs($this->usuario('gestora'))->postJson('/api/dossies/PA-0310-2017/volumes/1/controle-imagem', ['medidas' => [1 => ['dpi' => 300]]])->assertStatus(422);
        $this->actingAs($this->usuario('operador'))->postJson('/api/dossies/PA-0458-2019/volumes/1/controle-imagem', ['medidas' => [1 => ['dpi' => 300]]])->assertForbidden();
    }

    public function test_tamanho_da_amostra_pela_hipergeometrica_com_aceitacao_zero(): void
    {
        $this->assertSame(0, ConferenciaAmostral::tamanhoAmostra(0));
        $this->assertSame(1, ConferenciaAmostral::tamanhoAmostra(1));
        // N = 10 e 2%: um único defeito possível; só a conferência completa garante 95%.
        $this->assertSame(10, ConferenciaAmostral::tamanhoAmostra(10, 0.95, 0.02));
        // N = 100, 2 defeitos: (100−n)(99−n)/(100·99) ≤ 0,05 → n = 78.
        $this->assertSame(78, ConferenciaAmostral::tamanhoAmostra(100, 0.95, 0.02));
        $grande = ConferenciaAmostral::tamanhoAmostra(100000, 0.95, 0.02);
        $this->assertGreaterThan(140, $grande);
        $this->assertLessThan(160, $grande, 'Lote grande tende ao plano binomial (≈ 149 páginas).');

        $ids = range(1, 500);
        $this->assertSame(ConferenciaAmostral::sortear($ids, 20, 'semente'), ConferenciaAmostral::sortear($ids, 20, 'semente'), 'Sorteio reprodutível pela semente.');
        $this->assertNotSame(ConferenciaAmostral::sortear($ids, 20, 'semente'), ConferenciaAmostral::sortear($ids, 20, 'outra'));
    }

    public function test_lote_de_alta_confianca_e_conferido_por_amostra_e_erro_manda_para_conferencia_integral(): void
    {
        $lote = Lote::query()->whereHas('volumes', fn ($q) => $q->whereHas('dossie', fn ($d) => $d->where('codigo', 'PA-0458-2019')))->firstOrFail();
        $gestora = $this->usuario('gestora');

        $r = $this->actingAs($gestora)->postJson('/api/lotes/'.$lote->codigo.'/amostragem')->assertCreated()->json();
        $this->assertSame(ConferenciaAmostral::tamanhoAmostra($r['populacao']), $r['tamanho_amostra']);
        $this->assertCount($r['tamanho_amostra'], $r['paginas']);
        $ids = Pagina::query()->whereIn('volume_id', $lote->volumes()->select('id'))->whereNotNull('ordem_no_pdf')->orderBy('id')->pluck('id')->all();
        $this->assertSame(ConferenciaAmostral::sortear($ids, $r['tamanho_amostra'], $r['semente']), $r['paginas'], 'Um auditor refaz a lista com a semente.');
        $this->actingAs($gestora)->postJson('/api/lotes/'.$lote->codigo.'/amostragem')->assertStatus(422);

        $this->actingAs($gestora)->postJson('/api/amostragens/'.$r['amostragem'].'/decisao', ['erros' => 1])->assertOk()->assertJsonPath('resultado', 'conferencia_integral');
        $this->actingAs($gestora)->postJson('/api/amostragens/'.$r['amostragem'].'/decisao', ['erros' => 0])->assertStatus(422);
        $this->assertSame('conferencia_integral', Amostragem::query()->find($r['amostragem'])->resultado);
    }

    public function test_lote_com_pagina_de_baixa_confianca_nao_vai_para_amostragem(): void
    {
        $lote = Lote::query()->whereHas('volumes', fn ($q) => $q->whereHas('dossie', fn ($d) => $d->where('codigo', 'PA-0512-2020')))->firstOrFail();
        $pagina = Pagina::query()->whereIn('volume_id', $lote->volumes()->select('id'))->whereNotNull('texto_ocr')->firstOrFail();
        $pagina->update(['confianca_ocr' => 0.42]);

        $mensagem = $this->actingAs($this->usuario('gestora'))->postJson('/api/lotes/'.$lote->codigo.'/amostragem')->assertStatus(422)->json('message');
        $this->assertStringContainsString('conferência página a página', $mensagem);
    }
}
