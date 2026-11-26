<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\AcervoDeDemonstracao;
use Tests\TestCase;

/**
 * Permissão no servidor antes de qualquer busca (especificação, seção 10, regra 9; seção 11):
 * a busca devolve folhas, nunca casa texto de dossiê que o perfil não pode ver, e quem não pode ver
 * recebe o mesmo "não encontrado" de um dossiê inexistente. Ações arquivísticas só para gestora e admin.
 */
class PermissaoBuscaTest extends TestCase
{
    use AcervoDeDemonstracao;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->semearAcervo();
    }

    public function test_busca_devolve_a_folha_com_processo_volume_e_numero(): void
    {
        $resposta = $this->actingAs($this->usuario('gestora'))->getJson('/api/busca/folhas?q=medições obra')->assertOk();

        $this->assertGreaterThan(50, $resposta->json('total'));
        $this->assertSame('Processo 0123/2014, volume 2, fl. 301', $resposta->json('folhas.0.rotulo'));
        $this->assertSame(['dossie' => 'PA-0123-2014', 'volume' => 2, 'folha' => 301], array_intersect_key($resposta->json('folhas.0'), array_flip(['dossie', 'volume', 'folha'])));
        $this->assertSame(1, Auditoria::query()->where('acao', 'busca.folhas')->count());
    }

    public function test_permissao_vale_antes_da_busca(): void
    {
        // Texto existe só no processo sigiloso da Administração.
        $this->actingAs($this->usuario('gestora'))->getJson('/api/busca/folhas?q=disciplinar')->assertOk()->assertJsonPath('folhas.0.dossie', 'PA-0077-2012');

        foreach ([$this->usuario('consulta', 'SEFIN'), $this->usuario('comissao'), $this->usuario('ouvidoria')] as $semAcesso) {
            $this->actingAs($semAcesso)->getJson('/api/busca/folhas?q=disciplinar')
                ->assertOk()->assertJsonPath('total', 0)->assertJsonPath('folhas', []);
        }

        // Consulta de Finanças: restrito só da própria secretaria; o restrito da Educação não aparece nem na contagem.
        $consulta = $this->usuario('consulta', 'SEFIN');
        $this->actingAs($consulta)->getJson('/api/busca/folhas?q=merenda')->assertJsonPath('folhas.0.dossie', 'PA-0310-2017');
        $this->actingAs($consulta)->getJson('/api/busca/folhas?q=pedro')->assertJsonPath('total', 0);
    }

    public function test_sem_acesso_recebe_o_mesmo_404_de_um_dossie_inexistente(): void
    {
        $consulta = $this->usuario('consulta', 'SEFIN');

        $semAcesso = $this->actingAs($consulta)->getJson('/api/dossies/PA-0077-2012')->assertNotFound();
        $inexistente = $this->actingAs($consulta)->getJson('/api/dossies/PA-9999-9999')->assertNotFound();
        $this->assertSame($inexistente->getContent(), $semAcesso->getContent());

        $codigos = array_column($this->actingAs($consulta)->getJson('/api/dossies')->assertOk()->json('dossies'), 'codigo');
        $this->assertSame(['PA-0310-2017', 'PA-0458-2019'], $codigos);

        $this->assertSame(1, Auditoria::query()->where('acao', 'dossie.negado')->count());
        $this->assertSame(1, Auditoria::query()->where('acao', 'dossie.nao_encontrado')->count());
    }

    public function test_usuario_de_outro_orgao_nao_ve_nada_nem_publico(): void
    {
        $outro = \App\Models\Orgao::query()->create(['nome' => 'Câmara Municipal de Teste', 'sigla' => 'CMT', 'uf' => 'MA', 'tipo' => 'camara']);
        $admin = $this->usuario('admin');
        $admin->update(['orgao_id' => $outro->id]);

        $this->actingAs($admin)->getJson('/api/dossies')->assertOk()->assertJsonPath('dossies', []);
        $this->actingAs($admin)->getJson('/api/busca/folhas?q=alvará')->assertOk()->assertJsonPath('total', 0);
        $this->actingAs($admin)->getJson('/api/dossies/PA-0458-2019')->assertNotFound();
    }

    public function test_dossie_mostra_volumes_com_os_13_metadados_e_a_contagem(): void
    {
        $dados = $this->actingAs($this->usuario('gestora'))->getJson('/api/dossies/PA-0458-2019')->assertOk()->json();

        $this->assertSame(86, $dados['volumes'][0]['folhas_declaradas']);
        $this->assertSame(85, $dados['volumes'][0]['folhas_lidas']);
        $this->assertFalse($dados['volumes'][0]['contagem_confere']);
        $this->assertCount(14, $dados['volumes'][0]['metadados'], '13 metadados do Decreto, com data e local da digitalização em dois campos.');
    }

    public function test_so_gestora_e_admin_justificam_e_certificam_pela_api(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('pdfa/PA-0458-2019-v1.pdf', '%PDF-1.7 alvará');
        $this->dossie('PA-0458-2019')->volumes->first()->update(['caminho_pdfa' => 'pdfa/PA-0458-2019-v1.pdf']);

        // Vê (público), mas não pode gerir: 403. Não vê (sigiloso): 404, sem revelar que existe.
        $this->actingAs($this->usuario('consulta', 'SEFIN'))->postJson('/api/dossies/PA-0458-2019/volumes/1/certificar')->assertForbidden();
        $this->actingAs($this->usuario('consulta', 'SEFIN'))->postJson('/api/dossies/PA-0077-2012/volumes/1/certificar')->assertNotFound();
        $this->actingAs($this->usuario('operador'))->postJson('/api/dossies/PA-0458-2019/juntadas', ['motivo' => 'Teste de juntada', 'folhas' => 2])->assertForbidden();

        $gestora = $this->usuario('gestora');
        $this->actingAs($gestora)->postJson('/api/dossies/PA-0458-2019/volumes/1/certificar')
            ->assertStatus(422)->assertJsonPath('message', 'As folhas declaradas (86) e lidas (85) não batem. Justifique a diferença antes de certificar.');
        $this->actingAs($gestora)->postJson('/api/dossies/PA-0458-2019/volumes/1/justificativa', ['motivo' => 'A folha 86 está em branco no papel.'])->assertOk();
        $this->actingAs($gestora)->postJson('/api/dossies/PA-0458-2019/volumes/1/certificar')
            ->assertOk()->assertJsonPath('status', 'certificado')->assertJsonPath('hash_sha256', hash('sha256', '%PDF-1.7 alvará'));

        $this->actingAs($gestora)->postJson('/api/dossies/PA-0458-2019/volumes/1/metadados', ['campos' => ['meta_assunto' => 'Alvará de construção residencial'], 'motivo' => 'Assunto revisado pela CPAD.'])
            ->assertCreated()->assertJsonPath('versao_metadados', 1);
        // A API mostra os metadados vigentes (com a correção); o registro certificado não muda.
        $this->actingAs($gestora)->getJson('/api/dossies/PA-0458-2019')
            ->assertJsonPath('volumes.0.metadados.Assunto', 'Alvará de construção residencial')->assertJsonPath('volumes.0.versao_metadados', 1);
        $this->assertNull(Auditoria::verificarCadeia());
    }
}
