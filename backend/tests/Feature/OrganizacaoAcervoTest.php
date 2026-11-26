<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Dossie;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AcervoDeDemonstracao;
use Tests\TestCase;

/**
 * Modelo de organização por órgão (especificação, seção 3.1 e 3.2; decisão D1): híbrido por padrão,
 * pastas ou metadados por escolha, ordem das pastas configurável, nada movido ao trocar, só gestora e
 * admin alteram, toda mudança na auditoria e navegação sempre filtrada pela permissão.
 */
class OrganizacaoAcervoTest extends TestCase
{
    use AcervoDeDemonstracao;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->semearAcervo();
    }

    public function test_padrao_e_hibrido_com_pastas_virtuais_e_facetas(): void
    {
        $gestora = $this->usuario('gestora');

        $this->actingAs($gestora)->getJson('/api/configuracao/organizacao')
            ->assertOk()
            ->assertJsonPath('organization_model', 'hybrid')
            ->assertJsonPath('niveis_da_arvore', ['secretaria', 'classe', 'ano'])
            ->assertJsonPath('modulos_ia.classificacao_api', false);

        $nav = $this->actingAs($gestora)->getJson('/api/acervo/navegacao')->assertOk()->json();
        $this->assertSame('hybrid', $nav['modelo']);
        $this->assertSame('secretaria', $nav['arvore'][0]['nivel']);
        $this->assertArrayHasKey('ano', $nav['facetas']);
        $this->assertSame(5, array_sum(array_column($nav['arvore'], 'total')));
    }

    public function test_trocar_o_modelo_muda_a_visao_sem_mover_nenhum_dossie(): void
    {
        $gestora = $this->usuario('gestora');
        $antes = Dossie::query()->orderBy('id')->get(['id', 'fundo_id', 'classe_id', 'ano', 'updated_at'])->toArray();

        $this->actingAs($gestora)->putJson('/api/configuracao/organizacao', ['organization_model' => 'folders'])
            ->assertOk()->assertJsonPath('niveis_da_arvore', ['secretaria', 'classe', 'ano']);
        $pastas = $this->actingAs($gestora)->getJson('/api/acervo/navegacao')->json();
        $this->assertSame([], $pastas['facetas'], 'No modelo por pastas não há facetas.');

        $this->actingAs($gestora)->putJson('/api/configuracao/organizacao', ['organization_model' => 'metadata'])->assertOk();
        $metadados = $this->actingAs($gestora)->getJson('/api/acervo/navegacao')->json();
        $this->assertSame([], $metadados['arvore'], 'No modelo por metadados não há árvore.');
        $this->assertNotEmpty($metadados['facetas']['secretaria']);

        $this->actingAs($gestora)->putJson('/api/configuracao/organizacao', [
            'organization_model' => 'hybrid', 'ordem_pastas' => ['ano', 'secretaria', 'classe'],
        ])->assertOk();
        $hibrido = $this->actingAs($gestora)->getJson('/api/acervo/navegacao')->json();
        $this->assertSame('ano', $hibrido['arvore'][0]['nivel']);
        $this->assertSame('secretaria', $hibrido['arvore'][0]['filhos'][0]['nivel']);

        $depois = Dossie::query()->orderBy('id')->get(['id', 'fundo_id', 'classe_id', 'ano', 'updated_at'])->toArray();
        $this->assertSame($antes, $depois, 'Trocar o modelo não pode mover nem alterar dossiês.');

        $this->assertSame(3, Auditoria::query()->where('acao', 'configuracao.alterada')->count());
        $this->assertNull(Auditoria::verificarCadeia());
    }

    public function test_valores_invalidos_sao_recusados(): void
    {
        $gestora = $this->usuario('gestora');

        $this->actingAs($gestora)->putJson('/api/configuracao/organizacao', ['organization_model' => 'pastas'])->assertStatus(422);
        $this->actingAs($gestora)->putJson('/api/configuracao/organizacao', ['ordem_pastas' => ['ano', 'ano', 'classe']])->assertStatus(422);
        $this->actingAs($gestora)->putJson('/api/configuracao/organizacao', ['limite_confianca' => 0.3])->assertStatus(422);
        $this->actingAs($gestora)->putJson('/api/configuracao/organizacao', ['modulos_ia' => ['gpt_qualquer' => true]])->assertStatus(422);
        // Modo IA no lote só com o módulo de classificação ligado.
        $this->actingAs($gestora)->putJson('/api/configuracao/organizacao', ['modo_separacao_padrao' => 'ia'])
            ->assertStatus(422)->assertJsonPath('message', 'O modo "organizado pela IA" exige o módulo de classificação ligado.');
        $this->actingAs($gestora)->putJson('/api/configuracao/organizacao', ['modulos_ia' => ['classificacao_api' => true], 'modo_separacao_padrao' => 'ia'])
            ->assertOk()->assertJsonPath('modo_separacao_padrao', 'ia');
    }

    public function test_sigilosos_e_saude_nunca_saem_mesmo_se_a_lista_vier_vazia(): void
    {
        $this->actingAs($this->usuario('admin'))->putJson('/api/configuracao/organizacao', ['nunca_sai' => []])
            ->assertOk()->assertJsonPath('nunca_sai', ['sigiloso', 'saude']);
    }

    public function test_so_gestora_e_admin_alteram(): void
    {
        foreach (['consulta', 'comissao', 'ouvidoria', 'operador', 'auditor'] as $perfil) {
            $this->actingAs($this->usuario($perfil))->putJson('/api/configuracao/organizacao', ['organization_model' => 'folders'])
                ->assertForbidden();
        }
        $this->actingAs($this->usuario('consulta'))->getJson('/api/configuracao/organizacao')->assertOk()->assertJsonPath('organization_model', 'hybrid');
        $this->assertSame(0, Auditoria::query()->where('acao', 'configuracao.alterada')->count());
    }

    public function test_navegacao_so_conta_dossies_que_o_perfil_pode_ver(): void
    {
        // Consulta de Finanças: vê o público de qualquer secretaria e o restrito de Finanças; nunca sigiloso.
        $nav = $this->actingAs($this->usuario('consulta', 'SEFIN'))->getJson('/api/acervo/navegacao')->json();

        $this->assertSame(2, array_sum(array_column($nav['arvore'], 'total')));
        $rotulos = array_column($nav['arvore'], 'rotulo');
        $this->assertNotContains('Administração', $rotulos, 'O processo sigiloso da Administração não pode aparecer nem na contagem.');
    }
}
