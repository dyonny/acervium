<?php

namespace Tests\Feature;

use App\Exceptions\RegraArquivistica;
use App\Models\Auditoria;
use App\Models\Caixa;
use App\Models\Congelamento;
use App\Models\MovimentacaoCaixa;
use App\Servicos\Eliminacao;
use App\Support\QrAssinado;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AcervoDeDemonstracao;
use Tests\TestCase;

/**
 * Seção 13, itens 6 a 9 e 13: onde está o original, empréstimo com cadeia de custódia, congelamento
 * (legal hold), dossiês por relação e leitura do QR da caixa pelo celular.
 */
class CustodiaTest extends TestCase
{
    use AcervoDeDemonstracao;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->semearAcervo();
        config(['acervium.qr.chave' => 'chave-de-teste']);
    }

    public function test_onde_esta_o_original_e_cadeia_de_custodia_do_emprestimo(): void
    {
        $consulta = $this->usuario('consulta', 'SEFIN');
        $this->actingAs($consulta)->getJson('/api/dossies/PA-0310-2017/original')->assertOk()
            ->assertJsonPath('caixa', 'CX-PA-0310-2017')
            ->assertJsonPath('endereco', 'Arquivo Público Municipal, Depósito 1, estante E2, prateleira P2, posição 3')
            ->assertJsonPath('situacao', 'no_arquivo');
        $this->actingAs($consulta)->getJson('/api/dossies/PA-0077-2012/original')->assertNotFound();
        $this->actingAs($consulta)->postJson('/api/dossies/PA-0310-2017/emprestimos', ['retirado_por' => 'Alguém'])->assertForbidden();

        $gestora = $this->usuario('gestora');
        $this->actingAs($gestora)->postJson('/api/dossies/PA-0310-2017/emprestimos', ['retirado_por' => 'Procuradoria fictícia', 'devolucao_prevista' => now()->subDay()->toDateString()])->assertStatus(422);
        $this->actingAs($gestora)->postJson('/api/dossies/PA-0310-2017/emprestimos', ['retirado_por' => 'Procuradoria fictícia', 'devolucao_prevista' => now()->addDays(7)->toDateString()])
            ->assertCreated()->assertJsonPath('situacao', 'emprestado')->assertJsonPath('emprestimo.retirado_por', 'Procuradoria fictícia');
        $this->assertSame('emprestada', Caixa::query()->where('codigo', 'CX-PA-0310-2017')->value('situacao'));
        $this->actingAs($gestora)->postJson('/api/dossies/PA-0310-2017/emprestimos', ['retirado_por' => 'Outra pessoa'])->assertStatus(422);

        $this->actingAs($gestora)->postJson('/api/dossies/PA-0310-2017/devolucao', ['observacao' => 'Sem avarias'])->assertOk()
            ->assertJsonPath('situacao', 'no_arquivo')->assertJsonPath('historico.0.retirado_por', 'Procuradoria fictícia');
        $this->actingAs($gestora)->postJson('/api/dossies/PA-0310-2017/devolucao')->assertStatus(422);
        $caixa = Caixa::query()->where('codigo', 'CX-PA-0310-2017')->first();
        $this->assertSame(['devolucao', 'emprestimo'], MovimentacaoCaixa::query()->where('caixa_id', $caixa->id)->orderByDesc('id')->pluck('tipo')->all());
        $this->assertSame(1, Auditoria::query()->where('acao', 'original.retirado')->count());
        $this->assertStringNotContainsString('Procuradoria', json_encode(Auditoria::query()->where('acao', 'original.retirado')->first()->detalhes), 'Nome de quem retirou fica no empréstimo, não na trilha.');
        // Consulta vê onde está, mas não quem retirou nem o histórico.
        $this->actingAs($gestora)->postJson('/api/dossies/PA-0310-2017/emprestimos', ['retirado_por' => 'Servidor fictício'])->assertCreated();
        $visto = $this->actingAs($consulta)->getJson('/api/dossies/PA-0310-2017/original')->assertOk()->json();
        $this->assertArrayNotHasKey('historico', $visto);
        $this->assertArrayNotHasKey('retirado_por', $visto['emprestimo']);
        $this->actingAs($gestora)->postJson('/api/dossies/PA-0310-2017/devolucao')->assertOk();
        $this->assertSame(2, Auditoria::query()->where('acao', 'original.devolvido')->count());
    }

    public function test_congelamento_bloqueia_eliminacao_e_liberacao_fica_no_historico(): void
    {
        $gestora = $this->usuario('gestora');
        $this->actingAs($gestora)->postJson('/api/dossies/PA-0458-2019/congelamento', ['motivo' => 'curto'])->assertStatus(422);
        $this->actingAs($gestora)->postJson('/api/dossies/PA-0458-2019/congelamento', ['motivo' => 'Ação civil pública fictícia em andamento', 'referencia' => '0000000-00.2026.8.10.0000'])
            ->assertCreated()->assertJsonPath('legal_hold', true);
        $this->actingAs($gestora)->postJson('/api/dossies/PA-0458-2019/congelamento', ['motivo' => 'Outro motivo qualquer de teste'])->assertStatus(422);

        try {
            app(Eliminacao::class)->incluirNaListagem($this->dossie('PA-0458-2019'), $gestora);
            $this->fail('Dossiê congelado entrou na listagem de eliminação.');
        } catch (RegraArquivistica $e) {
            $this->assertStringContainsString('congelado (legal hold)', $e->getMessage());
        }

        $this->actingAs($gestora)->postJson('/api/dossies/PA-0458-2019/congelamento/liberar', ['motivo' => 'Trânsito em julgado da ação fictícia'])->assertOk()->assertJsonPath('legal_hold', false);
        $this->assertFalse($this->dossie('PA-0458-2019')->legal_hold);
        $historico = Congelamento::query()->first();
        $this->assertNotNull($historico->liberado_em);
        $this->assertSame('Trânsito em julgado da ação fictícia', $historico->motivo_liberacao);
        $this->actingAs($this->usuario('consulta'))->postJson('/api/dossies/PA-0458-2019/congelamento', ['motivo' => 'Tentativa sem permissão'])->assertForbidden();
    }

    public function test_dossies_por_relacao_respeitam_a_permissao(): void
    {
        $r = $this->actingAs($this->usuario('gestora'))->getJson('/api/relacoes?tipo=fornecedor&identificador=00.111.222/0001-00')->assertOk();
        $this->assertSame(['PA-0123-2014', 'PA-0512-2020'], array_column($r->json('dossies'), 'codigo'));
        $this->assertSame('Construtora Fictícia Norte Ltda.', $r->json('nome'));
        $this->actingAs($this->usuario('gestora'))->getJson('/api/relacoes?tipo=fornecedor&identificador=00111222000100')->assertJsonPath('total', 2);

        // Consulta de Finanças não vê os restritos de Educação e Assistência Social.
        $this->actingAs($this->usuario('consulta', 'SEFIN'))->getJson('/api/relacoes?tipo=fornecedor&identificador=00111222000100')->assertJsonPath('total', 0)->assertJsonPath('nome', null);
        $this->actingAs($this->usuario('gestora'))->getJson('/api/relacoes?tipo=parente&identificador=1')->assertStatus(422);
        $registro = Auditoria::query()->where('acao', 'relacao.consultada')->first();
        $this->assertSame('fornecedor', $registro->alvo);
        $this->assertStringNotContainsString('0011', json_encode($registro->detalhes), 'Nada do identificador vai para a auditoria.');
        $this->actingAs($this->usuario('operador'))->getJson('/api/relacoes?tipo=fornecedor&identificador=00111222000100')->assertForbidden();
    }

    public function test_qr_da_caixa_lido_pelo_celular_e_movimentacao(): void
    {
        $token = QrAssinado::assinar(['t' => 'cx', 'id' => 'CX-PA-0458-2019'], 'chave-de-teste');
        $operador = $this->usuario('operador');

        $this->actingAs($operador)->getJson('/api/caixas/qr?token='.urlencode($token))->assertOk()
            ->assertJsonPath('codigo', 'CX-PA-0458-2019')->assertJsonPath('situacao', 'no_arquivo')->assertJsonPath('secretaria', 'SEINFRA');
        $this->actingAs($operador)->getJson('/api/caixas/qr?token='.urlencode(substr($token, 0, -1).'0'))->assertStatus(422);
        $this->actingAs($operador)->getJson('/api/caixas/qr?token='.urlencode(QrAssinado::assinar(['t' => 'sp', 'id' => 'X'], 'chave-de-teste')))->assertStatus(422);
        $this->actingAs($this->usuario('consulta'))->getJson('/api/caixas/qr?token='.urlencode($token))->assertForbidden();

        $this->actingAs($operador)->postJson('/api/caixas/CX-PA-0458-2019/movimentacoes', ['tipo' => 'saida_para_digitalizacao'])
            ->assertCreated()->assertJsonPath('situacao', 'em_digitalizacao')->assertJsonPath('movimentacoes.0.tipo', 'saida_para_digitalizacao');
        $this->actingAs($operador)->postJson('/api/caixas/CX-PA-0458-2019/movimentacoes', ['tipo' => 'saida_para_digitalizacao'])->assertStatus(422);
        $this->assertSame(1, Auditoria::query()->where('acao', 'caixa.movimentada')->count());

        // Caixa de cadastro antigo, sem órgão, não é de ninguém; operador de outra secretaria não vê a caixa.
        $semOrgao = Caixa::query()->create(['codigo' => 'CX-ANTIGA-001', 'serie_id' => \App\Models\Serie::query()->value('id'), 'deposito' => 'Depósito antigo', 'estante' => 'E1', 'prateleira' => 'P1']);
        $this->actingAs($operador)->getJson('/api/caixas/qr?token='.urlencode(QrAssinado::assinar(['t' => 'cx', 'id' => $semOrgao->codigo], 'chave-de-teste')))->assertNotFound();
        $this->actingAs($operador)->postJson('/api/caixas/'.$semOrgao->codigo.'/movimentacoes', ['tipo' => 'saida_para_digitalizacao'])->assertNotFound();
        $this->actingAs($this->usuario('operador', 'SEFIN'))->getJson('/api/caixas/qr?token='.urlencode($token))->assertNotFound();
    }

    public function test_pagina_de_campo_libera_a_camera_so_nela(): void
    {
        $operador = $this->usuario('operador');
        $campo = $this->actingAs($operador)->get('/campo')->assertOk()->assertSee('Leitura de caixa');
        $this->assertStringContainsString('camera=(self)', $campo->headers->get('Permissions-Policy'));
        $this->assertStringContainsString('camera=()', $this->actingAs($operador)->get('/')->headers->get('Permissions-Policy'));
        auth()->logout();
        $this->get('/campo')->assertRedirect();
    }
}
