<?php

namespace Tests\Feature;

use App\Models\PedidoLai;
use App\Models\VersaoTarjada;
use App\Servicos\Lai\Tarja;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\AcervoDeDemonstracao;
use Tests\TestCase;

/**
 * Seção 9.8 e seção 13, item 10: pedidos LAI com prazo de 20 + 10 dias, tarja automática de dados pessoais
 * e de saúde, revisão humana antes de publicar e portal público só com o que foi publicado.
 */
class LaiTest extends TestCase
{
    use AcervoDeDemonstracao;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->semearAcervo();
    }

    public function test_tarja_dados_pessoais_e_de_saude(): void
    {
        $t = new Tarja;
        $r = $t->tarjar('CPF 529.982.247-25 e 52998224725; não-CPF 11111111111. E-mail maria@exemplo.com, tel. (98) 98765-4321, '
            .'RG 1234567-8 SSP/MA, cartão SUS 898 0012 3456 7890, diagnóstico CID F32.1. Processo 0123/2014, contrato de 2026-10-14.');

        $this->assertSame(['E-mail' => 1, 'Cartão SUS' => 1, 'CPF' => 2, 'RG' => 1, 'Telefone' => 1, 'CID' => 1], $r['ocorrencias']);
        $this->assertStringNotContainsString('529.982.247-25', $r['texto']);
        $this->assertStringContainsString('11111111111', $r['texto'], 'Onze dígitos que não passam no dígito verificador não são CPF.');
        $this->assertStringContainsString('Processo 0123/2014', $r['texto']);
        $this->assertStringContainsString('2026-10-14', $r['texto']);
        $this->assertTrue(Tarja::cpfValido('529.982.247-25'));
        $this->assertFalse(Tarja::cpfValido('529.982.247-26'));
    }

    public function test_prazo_de_20_dias_prorrogavel_uma_vez_por_10_e_negativa_fundamentada(): void
    {
        $ouvidoria = $this->usuario('ouvidoria');
        $p = $this->actingAs($ouvidoria)->postJson('/api/lai/pedidos', ['solicitante' => 'Cidadão fictício', 'descricao' => 'Cópia do contrato de reforma da escola.'])
            ->assertCreated()->json();
        $this->assertMatchesRegularExpression('/^LAI-\d{4}-0001$/', $p['protocolo']);
        $this->assertSame(Carbon::today()->addDays(20)->toDateString(), $p['prazo_em']);
        $this->assertSame(20, $p['dias_restantes']);

        $this->actingAs($ouvidoria)->postJson('/api/lai/pedidos/'.$p['protocolo'].'/prorrogacao', ['motivo' => 'curto'])->assertStatus(422);
        $this->actingAs($ouvidoria)->postJson('/api/lai/pedidos/'.$p['protocolo'].'/prorrogacao', ['motivo' => 'Documento em caixa ainda não digitalizada.'])
            ->assertOk()->assertJsonPath('prazo_em', Carbon::today()->addDays(30)->toDateString())->assertJsonPath('prorrogado', true);
        $this->actingAs($ouvidoria)->postJson('/api/lai/pedidos/'.$p['protocolo'].'/prorrogacao', ['motivo' => 'Segunda prorrogação não cabe.'])->assertStatus(422);

        $this->actingAs($ouvidoria)->postJson('/api/lai/pedidos/'.$p['protocolo'].'/resposta', ['situacao' => 'negado', 'resposta' => 'Não.'])->assertStatus(422);
        $this->actingAs($ouvidoria)->postJson('/api/lai/pedidos/'.$p['protocolo'].'/resposta', ['situacao' => 'negado', 'resposta' => 'Informação pessoal protegida pelo art. 31 da Lei 12.527/2011.'])
            ->assertOk()->assertJsonPath('situacao', 'negado');
        $this->actingAs($ouvidoria)->postJson('/api/lai/pedidos/'.$p['protocolo'].'/resposta', ['situacao' => 'respondido', 'resposta' => 'Mudei de ideia.'])->assertStatus(422);
        $this->actingAs($this->usuario('consulta'))->getJson('/api/lai/pedidos')->assertForbidden();
        $this->assertSame([$p['protocolo'], 'LAI-DEMO-0001', 'LAI-DEMO-0002'], collect($this->actingAs($ouvidoria)->getJson('/api/lai/pedidos')->json('pedidos'))->pluck('protocolo')->sort()->values()->all());
    }

    public function test_versao_tarjada_revisada_vai_ao_portal_e_o_original_nunca(): void
    {
        $volume = $this->dossie('PA-0310-2017')->volumes->first();
        // Fixture: texto de OCR com dados pessoais. Gravado direto na tabela porque o volume já está certificado
        // (o modelo, corretamente, não deixa mudar página de volume certificado).
        DB::table('paginas')->where('volume_id', $volume->id)->where('ordem_no_pdf', 2)
            ->update(['texto_ocr' => 'Atesto o recebimento. Responsável: CPF 529.982.247-25, e-mail fiscal@exemplo.com.']);

        $this->actingAs($this->usuario('ouvidoria'))->postJson('/api/dossies/PA-0310-2017/volumes/1/tarja')->assertNotFound();
        $gestora = $this->usuario('gestora');
        $this->actingAs($gestora)->postJson('/api/dossies/PA-0458-2019/volumes/1/tarja')->assertStatus(422);
        $this->actingAs($gestora)->postJson('/api/dossies/PA-0077-2012/volumes/1/tarja')->assertStatus(422);

        $v = $this->actingAs($gestora)->postJson('/api/dossies/PA-0310-2017/volumes/1/tarja', ['pedido' => 'LAI-DEMO-0001'])->assertCreated()->json();
        $this->assertSame([['tipo' => 'E-mail', 'folha' => 2, 'lado' => 'frente', 'quantidade' => 1], ['tipo' => 'CPF', 'folha' => 2, 'lado' => 'frente', 'quantidade' => 1]], $v['ocorrencias']);
        $this->assertStringContainsString("[fl. 2]\nAtesto o recebimento. Responsável: CPF [tarjado: CPF], e-mail [tarjado: E-mail].", $v['texto']);
        $this->assertSame(PedidoLai::query()->where('protocolo', 'LAI-DEMO-0001')->value('id'), VersaoTarjada::query()->find($v['versao'])->pedido_lai_id);

        // Antes de publicar, o portal não mostra.
        $this->get('/transparencia/'.$v['versao'])->assertNotFound();
        $this->actingAs($this->usuario('ouvidoria'))->postJson('/api/lai/versoes/'.$v['versao'].'/publicacao')->assertForbidden();
        $this->actingAs($gestora)->postJson('/api/lai/versoes/'.$v['versao'].'/publicacao')->assertOk()->assertJsonPath('publicada', true);
        $this->actingAs($gestora)->postJson('/api/lai/versoes/'.$v['versao'].'/publicacao')->assertStatus(422);

        auth()->logout();
        $this->get('/transparencia')->assertOk()->assertSee('0310/2017')->assertSee('Contratação de merenda escolar');
        $this->get('/transparencia?q=merenda')->assertOk()->assertSee('0310/2017');
        $this->get('/transparencia?q=inexistente')->assertOk()->assertSee('Nenhum documento publicado');
        $pagina = $this->get('/transparencia/'.$v['versao'])->assertOk();
        $pagina->assertSee('[tarjado: CPF]')->assertDontSee('529.982.247-25')->assertDontSee('fiscal@exemplo.com');
        $pagina->assertSee('Demonstração – dados fictícios');
    }
}
