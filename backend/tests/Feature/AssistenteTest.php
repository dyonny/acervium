<?php

namespace Tests\Feature;

use App\Models\AcaoProposta;
use App\Models\ConfiguracaoOrgao;
use App\Servicos\Assistente\ProvedorAssistente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AcervoDeDemonstracao;
use Tests\TestCase;

/**
 * Seção 13, item 14: assistente de IA que só PROPÕE. Desligado por padrão; ligado, recebe só metadados de
 * dossiês que podem sair do servidor (nunca sigiloso nem saúde) e nada roda sem aprovação de servidor.
 */
class AssistenteTest extends TestCase
{
    use AcervoDeDemonstracao;
    use RefreshDatabase;

    /** Provedor falso: guarda o contexto recebido e devolve propostas fixas. */
    private object $provedor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->semearAcervo();
        $this->provedor = new class implements ProvedorAssistente
        {
            public array $contexto = [];

            public function nome(): string
            {
                return 'falso';
            }

            public function propor(string $pedido, array $contexto): array
            {
                $this->contexto = $contexto;

                return [
                    ['acao' => 'congelar', 'alvo' => 'PA-0458-2019', 'parametros' => ['motivo' => 'Denúncia fictícia em apuração pela controladoria'], 'justificativa' => 'Há apuração em curso.'],
                    ['acao' => 'congelar', 'alvo' => 'PA-0077-2012', 'justificativa' => 'Sigiloso: o provedor nem deveria conhecer.'],
                    ['acao' => 'apagar_dossie', 'alvo' => 'PA-0458-2019', 'justificativa' => 'Ação fora da lista.'],
                ];
            }
        };
    }

    private function ligarModulo(): void
    {
        ConfiguracaoOrgao::paraOrgao($this->dossie('PA-0458-2019')->orgao_id)->update(['modulos_ia' => ['assistente' => true]]);
    }

    public function test_desligado_por_padrao(): void
    {
        $this->actingAs($this->usuario('gestora'))->postJson('/api/assistente/propostas', ['pedido' => 'Congele os processos sob apuração'])
            ->assertStatus(422)->assertJsonPath('message', 'O assistente de IA está desligado neste órgão.');
        $this->ligarModulo();
        $this->actingAs($this->usuario('gestora'))->postJson('/api/assistente/propostas', ['pedido' => 'Congele os processos sob apuração'])
            ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_starts_with($m, 'O assistente de IA está desligado.'));
        $this->assertSame(0, AcaoProposta::query()->count());
    }

    public function test_so_propoe_sobre_o_que_pode_sair_e_so_executa_com_aprovacao(): void
    {
        $this->ligarModulo();
        $this->app->instance(ProvedorAssistente::class, $this->provedor);
        $this->dossie('PA-0512-2020')->update(['contem_dado_saude' => true]);
        $gestora = $this->usuario('gestora');

        $r = $this->actingAs($gestora)->postJson('/api/assistente/propostas', ['pedido' => 'Congele os processos sob apuração'])->assertCreated()->json('propostas');
        $codigos = array_column($this->provedor->contexto, 'codigo');
        $this->assertNotContains('PA-0077-2012', $codigos, 'Sigiloso nunca vai ao provedor.');
        $this->assertNotContains('PA-0512-2020', $codigos, 'Dado de saúde nunca vai ao provedor.');
        $this->assertContains('PA-0458-2019', $codigos);
        $this->assertArrayNotHasKey('interessado', $this->provedor->contexto[0], 'Só metadados mínimos, sem nome do interessado.');
        $this->assertCount(1, $r, 'Proposta de alvo fora do contexto e ação fora da lista são descartadas.');
        $this->assertFalse($this->dossie('PA-0458-2019')->legal_hold, 'Propor não executa nada.');

        $this->actingAs($this->usuario('consulta'))->postJson('/api/assistente/propostas/'.$r[0]['id'].'/decisao', ['aprovar' => true])->assertForbidden();
        $this->actingAs($gestora)->postJson('/api/assistente/propostas/'.$r[0]['id'].'/decisao', ['aprovar' => true])->assertOk()->assertJsonPath('situacao', 'executada');
        $this->assertTrue($this->dossie('PA-0458-2019')->legal_hold);
        $this->actingAs($gestora)->postJson('/api/assistente/propostas/'.$r[0]['id'].'/decisao', ['aprovar' => false])->assertStatus(422);
    }

    public function test_proposta_recusada_nao_muda_nada_e_falha_de_regra_fica_registrada(): void
    {
        $this->ligarModulo();
        $this->app->instance(ProvedorAssistente::class, $this->provedor);
        $gestora = $this->usuario('gestora');

        $id = $this->actingAs($gestora)->postJson('/api/assistente/propostas', ['pedido' => 'Congele os processos sob apuração'])->json('propostas.0.id');
        $this->actingAs($gestora)->postJson('/api/assistente/propostas/'.$id.'/decisao', ['aprovar' => false, 'motivo' => 'Sem base para congelar'])->assertOk()->assertJsonPath('situacao', 'recusada');
        $this->assertFalse($this->dossie('PA-0458-2019')->legal_hold);

        // Aprovada, mas a regra arquivística barra (já congelado): falhou, com a mensagem.
        $this->dossie('PA-0458-2019')->update(['legal_hold' => true]);
        $id2 = $this->actingAs($gestora)->postJson('/api/assistente/propostas', ['pedido' => 'Congele os processos sob apuração'])->json('propostas.0.id');
        $this->actingAs($gestora)->postJson('/api/assistente/propostas/'.$id2.'/decisao', ['aprovar' => true])->assertOk()
            ->assertJsonPath('situacao', 'falhou')->assertJsonPath('resultado.erro', 'Este dossiê já está congelado.');
    }
}
