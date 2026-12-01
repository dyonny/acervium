<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Estacao;
use App\Models\RecebimentoEstacao;
use App\Servicos\Estacao\ReceberDaEstacao;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\AcervoDeDemonstracao;
use Tests\TestCase;

/**
 * Seção 13, item 12: estação de escaneamento que funciona sem internet e envia depois (worker/estacao).
 * O envio é assinado com o segredo da estação; o mesmo vetor é conferido no teste Python.
 */
class EstacaoTest extends TestCase
{
    use AcervoDeDemonstracao;
    use RefreshDatabase;

    private const CHAVE = 'chave-estacao-de-teste';

    protected function setUp(): void
    {
        parent::setUp();
        $this->semearAcervo();
        Storage::fake('local');
        Estacao::query()->create(['orgao_id' => $this->dossie('PA-0458-2019')->orgao_id, 'codigo' => 'EST-TESTE-01', 'nome' => 'Estação de teste', 'chave' => self::CHAVE]);
    }

    public function test_vetor_compartilhado_com_a_estacao_python(): void
    {
        $campos = ['estacao' => 'EST-TESTE-01', 'id_local' => '0f8b1c2e-0000-4000-8000-000000000001', 'lote' => 'LT-2026-0001', 'arquivo' => 'caixa-12.pdf',
            'sha256' => str_repeat('ab', 32), 'bytes' => '2048', 'paginas' => '12', 'capturado_em' => '2026-11-26T09:00:00-03:00', 'momento' => '2026-11-26T12:00:00+00:00'];
        $this->assertSame('522481301fe549d4defc3aee662a2fee102aae4d6cef33793b31bf15074326af', ReceberDaEstacao::assinar($campos, self::CHAVE));
    }

    /** @return array{0: array<string, string>, 1: UploadedFile} */
    private function envio(string $conteudo = '%PDF-1.4 caixa digitalizada offline', array $extra = [], ?string $chave = null): array
    {
        $campos = array_merge([
            'estacao' => 'EST-TESTE-01', 'id_local' => 'a1b2c3d4-0000-4000-8000-000000000042', 'lote' => 'LT-2026-0005', 'arquivo' => 'caixa-42.pdf',
            'sha256' => hash('sha256', $conteudo), 'bytes' => (string) strlen($conteudo), 'paginas' => '3',
            'capturado_em' => Carbon::now()->subHours(30)->toIso8601String(), 'momento' => Carbon::now()->toIso8601String(),
        ], $extra);
        $campos['assinatura'] = ReceberDaEstacao::assinar($campos, $chave ?? self::CHAVE);

        return [$campos, UploadedFile::fake()->createWithContent('qualquer.bin', $conteudo)];
    }

    public function test_envio_assinado_e_gravado_pelo_hash_e_reenvio_nao_duplica(): void
    {
        [$campos, $arquivo] = $this->envio();
        $r = $this->post('/api/estacao/recebimentos', $campos + ['conteudo' => $arquivo], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('novo', true)->json();
        Storage::disk('local')->assertExists('entrada/estacoes/EST-TESTE-01/'.$campos['sha256'].'.pdf');
        $this->assertSame($campos['sha256'], $r['sha256']);

        [$campos2, $arquivo2] = $this->envio();
        $this->post('/api/estacao/recebimentos', $campos2 + ['conteudo' => $arquivo2], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('novo', false);
        $this->assertSame(1, RecebimentoEstacao::query()->count());
        $this->assertNotNull(Estacao::query()->first()->ultimo_contato_em);
        $this->assertNotSame(self::CHAVE, DB::table('estacoes')->value('chave'), 'O segredo fica cifrado no banco.');
    }

    public function test_envio_adulterado_ou_antigo_e_recusado_e_registrado(): void
    {
        $tentativas = [
            'assinatura de outra chave' => $this->envio(chave: 'chave-errada'),
            'mensagem antiga (reenvio)' => $this->envio(extra: ['momento' => Carbon::now()->subHour()->toIso8601String()]),
            'arquivo diferente do declarado' => (function () { [$c] = $this->envio(); return [$c, UploadedFile::fake()->createWithContent('x.pdf', '%PDF-1.4 outro conteúdo')]; })(),
            'tipo não aceito' => $this->envio(extra: ['arquivo' => 'programa.exe']),
            'extensão PDF com conteúdo que não é PDF' => $this->envio('MZ executável disfarçado'),
            'estação desconhecida' => $this->envio(extra: ['estacao' => 'EST-NAO-EXISTE']),
        ];
        foreach ($tentativas as $caso => [$campos, $arquivo]) {
            $this->post('/api/estacao/recebimentos', $campos + ['conteudo' => $arquivo], ['Accept' => 'application/json'])->assertStatus(422);
            $this->assertSame(0, RecebimentoEstacao::query()->count(), $caso);
        }
        // Sem autenticação válida (chave errada, estação desconhecida) não entra na trilha imutável: vai para o log.
        $this->assertSame(count($tentativas) - 2, Auditoria::query()->where('acao', 'estacao.recusado')->count());

        // Estação desconhecida, desativada ou assinatura errada: a mesma resposta (não revela quais estações existem).
        $mensagem = 'Envio não autenticado: estação ou assinatura inválida.';
        [$c1, $a1] = $this->envio(extra: ['estacao' => 'EST-NAO-EXISTE']);
        $this->post('/api/estacao/recebimentos', $c1 + ['conteudo' => $a1], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonPath('message', $mensagem);
        Estacao::query()->update(['ativa' => false]);
        [$campos, $arquivo] = $this->envio();
        $this->post('/api/estacao/recebimentos', $campos + ['conteudo' => $arquivo], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonPath('message', $mensagem);
        // Separador da linha assinada não pode aparecer nos campos.
        Estacao::query()->update(['ativa' => true]);
        [$c2, $a2] = $this->envio(extra: ['lote' => 'LT|X']);
        $this->post('/api/estacao/recebimentos', $c2 + ['conteudo' => $a2], ['Accept' => 'application/json'])->assertStatus(422);
    }

    public function test_arquivo_recebido_e_ligado_ao_volume_e_segue_para_o_ocr(): void
    {
        [$campos, $arquivo] = $this->envio();
        $this->post('/api/estacao/recebimentos', $campos + ['conteudo' => $arquivo], ['Accept' => 'application/json'])->assertCreated();
        $gestora = $this->usuario('gestora');
        $pendentes = $this->actingAs($gestora)->getJson('/api/estacao/recebimentos')->assertOk()->json('recebimentos');
        $this->assertCount(1, $pendentes);
        $this->actingAs($this->usuario('consulta'))->getJson('/api/estacao/recebimentos')->assertForbidden();

        // Volume que já tem arquivo, certificado ou de outro lote: recusado, nada sobrescrito.
        $this->actingAs($gestora)->postJson('/api/estacao/recebimentos/'.$pendentes[0]['id'].'/vinculo', ['dossie' => 'PA-0310-2017', 'volume' => 1])->assertStatus(422);
        $this->actingAs($gestora)->postJson('/api/estacao/recebimentos/'.$pendentes[0]['id'].'/vinculo', ['dossie' => 'PA-0458-2019', 'volume' => 1])
            ->assertStatus(422)->assertJsonPath('message', 'O arquivo é do lote LT-2026-0005, mas o volume é de outro lote.');

        // Volume do lote LT-2026-0005, ainda sem arquivo: recebe o arquivo e o pedido de OCR.
        $volume = $this->dossie('PA-0512-2020')->volumes()->where('numero_volume', 1)->firstOrFail();
        $this->assertNull($volume->caminho_objeto);
        $r = $this->actingAs($gestora)->postJson('/api/estacao/recebimentos/'.$pendentes[0]['id'].'/vinculo', ['dossie' => 'PA-0512-2020', 'volume' => 1])->assertOk()->json();
        $this->assertTrue($r['ocr_pedido']);
        $volume->refresh();
        $this->assertSame('entrada/estacoes/EST-TESTE-01/'.$campos['sha256'].'.pdf', $volume->caminho_objeto);
        $this->assertSame('LT-2026-0005', $volume->lote->codigo);
        $fila = $this->app->make(\App\Servicos\Ocr\FilaOcr::class);
        $this->assertSame($volume->caminho_objeto, $fila->pedidos[0]['entrada']);
        $this->assertSame([], $this->actingAs($gestora)->getJson('/api/estacao/recebimentos')->json('recebimentos'));
        $this->actingAs($gestora)->postJson('/api/estacao/recebimentos/'.$pendentes[0]['id'].'/vinculo', ['dossie' => 'PA-0512-2020', 'volume' => 1])
            ->assertStatus(422)->assertJsonPath('message', 'Este arquivo já foi ligado a um volume.');
        $this->assertSame(1, \App\Models\Auditoria::query()->where('acao', 'estacao.vinculado')->count());
    }

    public function test_comando_cadastra_estacao_e_mostra_o_segredo_uma_vez(): void
    {
        $this->artisan('acervium:estacao-criar', ['codigo' => 'EST-SAUDE-01', 'nome' => 'Estação da Saúde', '--orgao' => 'ROS'])
            ->expectsOutputToContain('ACERVIUM_ESTACAO_CHAVE=')->assertSuccessful();
        $this->assertSame(64, strlen(Estacao::query()->where('codigo', 'EST-SAUDE-01')->first()->chave));
        $this->artisan('acervium:estacao-criar', ['codigo' => 'EST-SAUDE-01', 'nome' => 'Repetida', '--orgao' => 'ROS'])->assertFailed();
        // Sem órgão informado não há padrão (misturaria clientes).
        $this->artisan('acervium:estacao-criar', ['codigo' => 'EST-SEM-ORGAO', 'nome' => 'Sem órgão'])->assertFailed();
        $this->artisan('acervium:estacao-criar', ['codigo' => 'com espaço', 'nome' => 'Inválida'])->assertFailed();
    }
}
