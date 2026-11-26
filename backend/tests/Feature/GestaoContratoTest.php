<?php

namespace Tests\Feature;

use App\Models\Alerta;
use App\Models\Auditoria;
use App\Models\Classe;
use App\Models\ConfiguracaoOrgao;
use App\Models\EmprestimoOriginal;
use App\Models\Pagina;
use App\Models\PedidoLai;
use App\Models\Volume;
use App\Support\Soberania;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\AcervoDeDemonstracao;
use Tests\TestCase;

/**
 * Seção 12 (exportação BagIt, boletim de medição, soberania dos sigilosos e saúde, devolução do acervo) e
 * seção 13, itens 4, 5 e 11 (produtividade, duplicatas e alertas de prazo).
 */
class GestaoContratoTest extends TestCase
{
    use AcervoDeDemonstracao;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->semearAcervo();
    }

    public function test_boletim_de_medicao_conta_paginas_certificadas_do_mes(): void
    {
        $gestora = $this->usuario('gestora');
        $esperadas = Pagina::query()->whereIn('volume_id', Volume::query()->where('status', 'certificado')->select('id'))->whereNotNull('ordem_no_pdf')->count();

        $b = $this->actingAs($gestora)->getJson('/api/gestao/medicao?competencia=2026-10')->assertOk()->json();
        $this->assertSame(4, $b['total']['volumes'], 'Os 4 volumes certificados em outubro; os em conferência não contam.');
        $this->assertSame($esperadas, $b['total']['paginas'], 'Verso em branco sem imagem não conta.');
        $this->assertSame($esperadas, array_sum(array_column($b['por_secretaria'], 'paginas')));
        $this->assertSame([['chave' => 'separadores', 'volumes' => 4, 'paginas' => $esperadas]], $b['por_modo_separacao']);
        $this->assertSame(0, $this->actingAs($gestora)->getJson('/api/gestao/medicao?competencia=2026-09')->json('total.paginas'));

        $csv = $this->actingAs($gestora)->get('/api/gestao/medicao?competencia=2026-10&formato=csv')->assertOk();
        $this->assertStringStartsWith("\u{FEFF}competencia;dossie;volume", $csv->getContent());
        $this->assertStringContainsString('2026-10;TOTAL;4;;;;'.$esperadas, $csv->getContent());
        $this->actingAs($this->usuario('consulta'))->getJson('/api/gestao/medicao?competencia=2026-10')->assertForbidden();
        $this->assertSame(3, Auditoria::query()->where('acao', 'medicao.boletim')->count());
    }

    public function test_painel_de_produtividade_por_operador_e_estacao(): void
    {
        $p = $this->actingAs($this->usuario('admin'))->getJson('/api/gestao/produtividade?de=2026-10-01&ate=2026-10-31')->assertOk()->json();

        $this->assertSame(5, $p['total']['lotes']);
        $this->assertSame(230 + 200 + 150 + 85 + 120 + 40, $p['total']['paginas']);
        $this->assertSame(4, $p['total']['volumes_certificados']);
        $this->assertGreaterThan(0, $p['total']['paginas_por_hora']);
        $this->assertSame(['Estação de digitalização 1', 'Estação de digitalização 2', 'Estação offline (Saúde)'], collect($p['por_estacao'])->pluck('rotulo')->sort()->values()->all());
        $this->actingAs($this->usuario('operador'))->getJson('/api/gestao/produtividade')->assertForbidden();
    }

    public function test_duplicatas_por_imagem_e_texto_respeitam_a_permissao(): void
    {
        $vol = fn (string $c) => $this->dossie($c)->volumes->first()->id;
        // Imagem: diferença de 2 bits. Texto: o mesmo documento escaneado duas vezes (número da folha muda).
        Pagina::query()->where('volume_id', $vol('PA-0458-2019'))->where('ordem_no_pdf', 3)->update(['dhash' => 'ffff0000aaaa5555']);
        Pagina::query()->where('volume_id', $vol('PA-0512-2020'))->where('ordem_no_pdf', 5)->update(['dhash' => 'ffff0000aaaa5556']);
        $texto = str_repeat('Requerimento de alvará de construção residencial assinado pelo interessado em três vias, com memorial descritivo. ', 3);
        Pagina::query()->where('volume_id', $vol('PA-0458-2019'))->where('ordem_no_pdf', 10)->update(['texto_ocr' => $texto.' Folha 10.']);
        Pagina::query()->where('volume_id', $vol('PA-0458-2019'))->where('ordem_no_pdf', 40)->update(['texto_ocr' => mb_strtoupper($texto).' Folha 38.']);

        $pares = $this->actingAs($this->usuario('gestora'))->getJson('/api/gestao/duplicatas')->assertOk()->json('pares');
        $porCriterio = collect($pares)->groupBy(fn ($p) => implode('+', $p['criterios']));
        $this->assertSame(2, $porCriterio['imagem'][0]['distancia_imagem']);
        $this->assertStringContainsString('PA-0512-2020', $porCriterio['imagem'][0]['rotulo_b']);
        $this->assertCount(1, $porCriterio['texto']);

        // Gestão do contrato cruza todas as secretarias: gestora presa a uma secretaria não entra.
        $outra = $this->usuario('gestora', 'SEFIN');
        foreach (['/api/gestao/duplicatas', '/api/gestao/medicao?competencia=2026-10', '/api/gestao/produtividade', '/api/gestao/alertas', '/api/gestao/exportacoes'] as $rota) {
            $this->actingAs($outra)->getJson($rota)->assertForbidden();
        }
        $this->actingAs($outra)->postJson('/api/gestao/exportacoes')->assertForbidden();
    }

    public function test_alertas_de_guarda_lai_e_emprestimo_e_resolucao(): void
    {
        $hoje = Carbon::today();
        PedidoLai::query()->where('protocolo', 'LAI-DEMO-0001')->update(['prazo_em' => $hoje->copy()->addDays(2)]);
        PedidoLai::query()->create(['orgao_id' => $this->dossie('PA-0458-2019')->orgao_id, 'protocolo' => 'LAI-T-9', 'solicitante' => 'Fictício', 'descricao' => 'Pedido de teste vencido', 'recebido_em' => $hoje->copy()->subDays(25), 'prazo_em' => $hoje->copy()->subDays(5)]);
        $emp = EmprestimoOriginal::query()->create(['dossie_id' => $this->dossie('PA-0310-2017')->id, 'caixa_id' => $this->dossie('PA-0310-2017')->caixa_id, 'retirado_por' => 'Procuradoria fictícia', 'retirado_em' => $hoje->copy()->subDays(20), 'devolucao_prevista' => $hoje->copy()->subDay()]);
        // Classe eliminável com prazo curto: o processo de 2019 já cumpriu a guarda.
        Classe::query()->whereKey($this->dossie('PA-0458-2019')->classe_id)->update(['destinacao' => 'eliminacao', 'prazo_corrente_anos' => 1, 'prazo_intermediario_anos' => 1, 'valor_historico' => false]);

        $this->artisan('acervium:alertas')->expectsOutputToContain('ROS:')->assertSuccessful();

        $tipos = Alerta::query()->whereNull('resolvido_em')->pluck('tipo', 'referencia')->all();
        $this->assertSame('lai_a_vencer', $tipos['lai:LAI-DEMO-0001']);
        $this->assertSame('lai_vencido', $tipos['lai:LAI-T-9']);
        $this->assertSame('emprestimo_atrasado', $tipos['emprestimo:'.$emp->id]);
        $this->assertSame('guarda_vencida', $tipos['dossie:PA-0458-2019']);

        // Ouvidoria só vê os da LAI; congelado não gera alerta de guarda; devolução resolve o alerta.
        $this->assertSame(['lai_a_vencer', 'lai_vencido'], collect($this->actingAs($this->usuario('ouvidoria'))->getJson('/api/gestao/alertas')->json('alertas'))->pluck('tipo')->sort()->values()->all());
        $this->dossie('PA-0458-2019')->update(['legal_hold' => true]);
        $emp->update(['devolvido_em' => now()]);
        $this->actingAs($this->usuario('gestora'))->postJson('/api/gestao/alertas/gerar')->assertOk();
        $this->assertNotNull(Alerta::query()->where('referencia', 'dossie:PA-0458-2019')->value('resolvido_em'));
        $this->assertNotNull(Alerta::query()->where('referencia', 'emprestimo:'.$emp->id)->value('resolvido_em'));
    }

    public function test_exportacao_bagit_com_manifesto_que_confere_e_devolucao_assinada(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('acervo/PA-0123-2014/volume-1.pdf', '%PDF-1.7 volume certificado de demonstração');
        $gestora = $this->usuario('gestora');

        $p = $this->actingAs($gestora)->postJson('/api/gestao/exportacoes')->assertCreated()->json();
        $disco = Storage::disk('local');
        $this->assertSame(5, $p['dossies']);
        $this->assertSame(6, $p['volumes']);
        $this->assertSame("BagIt-Version: 1.0\nTag-File-Character-Encoding: UTF-8\n", $disco->get($p['caminho'].'/bagit.txt'));
        $manifesto = $disco->get($p['caminho'].'/manifest-sha256.txt');
        $this->assertSame(hash('sha256', $manifesto), $p['hash_manifesto']);
        $linhas = array_filter(explode("\n", $manifesto));
        $bytes = 0;
        foreach ($linhas as $linha) {
            [$hash, $arquivo] = explode('  ', $linha, 2);
            $this->assertSame($hash, hash('sha256', $disco->get($p['caminho'].'/'.$arquivo)), "Hash de {$arquivo} confere.");
            $bytes += $disco->size($p['caminho'].'/'.$arquivo);
        }
        $this->assertStringContainsString('Payload-Oxum: '.$bytes.'.'.count($linhas), $disco->get($p['caminho'].'/bag-info.txt'));
        $this->assertStringContainsString('data/PA-0123-2014/volume-1.pdf', $manifesto);
        $this->assertStringNotContainsString('data/PA-0123-2014/volume-2.pdf', $manifesto, 'PDF que não existe no disco não entra; o JSON diz arquivo_pdfa nulo.');
        $meta = json_decode($disco->get($p['caminho'].'/data/PA-0123-2014/volume-1.json'), true);
        $this->assertCount(14, $meta['metadados_decreto_10278']);
        $this->assertStringContainsString('<hash_sha256>', $disco->get($p['caminho'].'/data/PA-0123-2014/volume-1.xml'));
        foreach (explode("\n", trim($disco->get($p['caminho'].'/tagmanifest-sha256.txt'))) as $linha) {
            [$hash, $arquivo] = explode('  ', $linha, 2);
            $this->assertSame($hash, hash('sha256', $disco->get($p['caminho'].'/'.$arquivo)));
        }

        // Relatório de devolução só de pacote de devolução; assinado e com o hash do manifesto.
        $this->actingAs($gestora)->postJson('/api/gestao/exportacoes/'.$p['id'].'/relatorio-devolucao')->assertStatus(422);
        $d = $this->actingAs($gestora)->postJson('/api/gestao/exportacoes', ['finalidade' => 'devolucao'])->assertCreated()->json();
        $rel = $this->actingAs($gestora)->postJson('/api/gestao/exportacoes/'.$d['id'].'/relatorio-devolucao')->assertOk()->json();
        $this->assertSame($d['hash_manifesto'], $rel['pacote']['hash_manifesto_sha256']);
        $this->assertCount(6, $rel['volumes']);
        $this->assertNotEmpty($rel['assinatura']['assinatura'] ?? $rel['assinatura']);
        $this->assertTrue($disco->exists($d['caminho'].'.relatorio-devolucao.json'));
        // Gravado uma vez: pedir de novo devolve o mesmo relatório, mesmo que o acervo mude depois do pacote.
        $this->dossie('PA-0458-2019')->update(['assunto' => 'Assunto alterado depois do pacote']);
        $this->assertSame($rel['hash_relatorio_sha256'], $this->actingAs($gestora)->postJson('/api/gestao/exportacoes/'.$d['id'].'/relatorio-devolucao')->json('hash_relatorio_sha256'));
        $this->assertSame(1, Auditoria::query()->where('acao', 'devolucao.relatorio')->count());
        $this->assertSame(1, Auditoria::query()->where('acao', 'devolucao')->count());
        $this->actingAs($this->usuario('consulta'))->postJson('/api/gestao/exportacoes')->assertForbidden();
    }

    public function test_tela_de_gestao_so_para_quem_responde_pelo_orgao_inteiro(): void
    {
        $this->actingAs($this->usuario('gestora'))->get('/gestao')->assertOk()->assertSee('Gestão do contrato')->assertSee('js/gestao.js');
        $this->actingAs($this->usuario('admin'))->get('/gestao')->assertOk();
        $this->actingAs($this->usuario('gestora', 'SEFIN'))->get('/gestao')->assertForbidden();
        $this->actingAs($this->usuario('consulta'))->get('/gestao')->assertForbidden();
        $this->actingAs($this->usuario('ouvidoria'))->get('/gestao')->assertForbidden();
    }

    public function test_sigilosos_e_saude_nunca_saem_do_servidor(): void
    {
        $config = ConfiguracaoOrgao::paraOrgao($this->dossie('PA-0077-2012')->orgao_id);
        $this->assertFalse(Soberania::podeSair($this->dossie('PA-0077-2012'), $config));
        $saude = $this->dossie('PA-0458-2019');
        $this->assertTrue(Soberania::podeSair($saude, $config));
        $saude->contem_dado_saude = true;
        $this->assertSame('contém dado de saúde', Soberania::motivoRetencao($saude, $config));

        // Mesmo tentando tirar as regras fixas, elas continuam valendo.
        $config->nunca_sai = ['restrito'];
        $this->assertSame(['sigiloso', 'saude', 'restrito'], $config->nuncaSai());
        $this->assertFalse(Soberania::podeSair($this->dossie('PA-0310-2017'), $config), 'Regra do órgão: restrito também fica.');
    }
}
