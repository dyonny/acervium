<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Volume;
use App\Servicos\Painel\PainelArquivo;
use App\Support\SegundoFator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\AcervoDeDemonstracao;
use Tests\TestCase;

/**
 * Painel do arquivo: números reais do acervo, contando só o que o perfil pode abrir.
 * Acervo de demonstração: 6 volumes, 4 certificados em 20/10/2026; consulta de Finanças vê 2 (1 certificado).
 */
class PainelArquivoTest extends TestCase
{
    use AcervoDeDemonstracao;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-18 10:00:00');
        $this->semearAcervo();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function como(User $u): self
    {
        return $this->actingAs($u)->withSession([SegundoFator::SESSAO => ['id' => $u->id, 'em' => time()]]);
    }

    public function test_gestora_ve_o_painel_com_os_numeros_do_acervo(): void
    {
        $resposta = $this->como($this->usuario('gestora'))->get(route('painel'))->assertOk()->assertViewIs('painel')
            ->assertSee('Você tem acesso a 6 volumes')->assertSee('67% já valem como o original')
            ->assertSee('volumes certificados')->assertSee('nenhum nesta semana')
            ->assertSee('aguardando conferência')
            ->assertSee('Certificação por fundo')->assertSee('Evolução de 6 meses');
        $this->assertStringContainsString('aria-current="page">', $resposta->getContent());

        $dados = $resposta->viewData('dados');
        $this->assertSame(4, $dados['certificados']);
        $this->assertSame(2, $dados['em_andamento']);
        $this->assertSame(['jul/26', 'ago/26', 'set/26', 'out/26', 'nov/26', 'dez/26'], array_column($dados['evolucao'], 'mes'));
        $this->assertSame([0, 0, 0, 4, 0, 0], array_column($dados['evolucao'], 'total'));
        $this->assertSame(6, array_sum(array_column($dados['por_fundo'], 'total')));
    }

    public function test_consulta_so_conta_o_que_pode_abrir_e_nao_ve_filas_nem_lai(): void
    {
        $resposta = $this->como($this->usuario('consulta', 'SEFIN'))->get(route('painel'))->assertOk()
            ->assertSee('Você tem acesso a 2 volumes')->assertSee('50% já vale como o original')
            ->assertSee('volumes em andamento')
            ->assertDontSee('aguardando conferência')->assertDontSee('pedidos LAI em aberto')->assertDontSee('Meta do mês');

        $dados = $resposta->viewData('dados');
        $this->assertNull($dados['fila']);
        $this->assertNull($dados['lai']);
        $this->assertSame([], $dados['alertas']);
        $this->assertSame(2, array_sum(array_column($dados['por_fundo'], 'total')));
    }

    public function test_certificado_nesta_semana_aparece_no_cartao(): void
    {
        // certificado_em é protegido no modelo (só a certificação grava); aqui simula uma certificação de ontem.
        \Illuminate\Support\Facades\DB::table('volumes')->where('id', Volume::query()->where('status', 'certificado')->orderBy('id')->value('id'))
            ->update(['certificado_em' => Carbon::now()->subDay()]);

        $this->como($this->usuario('gestora'))->get(route('painel'))->assertOk()->assertSee('+1 nesta semana');
    }

    public function test_perfil_sem_volumes_liberados_fica_com_tudo_zerado(): void
    {
        $outro = \App\Models\Orgao::query()->create(['nome' => 'Câmara Municipal de Teste', 'sigla' => 'CMT', 'uf' => 'MA', 'tipo' => 'camara']);
        $usuario = $this->usuario('consulta');
        $usuario->update(['orgao_id' => $outro->id]);

        $dados = app(PainelArquivo::class)->resumo($usuario->fresh(), $outro->id);
        $this->assertSame(0, $dados['total']);
        $this->assertSame(0, $dados['percentual']);
        $this->assertSame([], $dados['por_fundo']);
    }
}
