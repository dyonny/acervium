<?php

namespace Tests\Feature;

use App\Exceptions\RegraArquivistica;
use App\Models\Auditoria;
use App\Models\MetadadoVersao;
use App\Models\Pagina;
use App\Models\Volume;
use App\Servicos\Certificacao\Assinador;
use App\Servicos\Certificacao\ServicoCertificacao;
use App\Servicos\Eliminacao;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\AcervoDeDemonstracao;
use Tests\TestCase;

/**
 * Regras com efeito legal (especificação, seção 10; decisão D4), exigidas na Fase 3:
 * bloqueio por contagem de folhas, imutabilidade do volume certificado e bloqueio de descarte de permanentes.
 */
class CertificacaoTest extends TestCase
{
    use AcervoDeDemonstracao;
    use RefreshDatabase;

    private ServicoCertificacao $servico;

    protected function setUp(): void
    {
        parent::setUp();
        $this->semearAcervo();
        Storage::fake('local');
        $this->servico = $this->app->make(ServicoCertificacao::class);
    }

    private function volumeEmConferencia(string $codigo): Volume
    {
        $volume = $this->dossie($codigo)->volumes->first();
        $volume->update(['caminho_pdfa' => 'pdfa/'.$codigo.'-v1.pdf']);
        Storage::disk('local')->put($volume->caminho_pdfa, '%PDF-1.7 conteúdo do '.$codigo);

        return $volume->refresh();
    }

    public function test_contagem_divergente_bloqueia_a_certificacao_ate_justificar(): void
    {
        $volume = $this->volumeEmConferencia('PA-0458-2019'); // 86 declaradas, 85 lidas
        $gestora = $this->usuario('gestora');

        try {
            $this->servico->certificar($volume, $gestora);
            $this->fail('Certificou com a contagem divergente.');
        } catch (RegraArquivistica $e) {
            $this->assertStringContainsString('declaradas (86) e lidas (85) não batem', $e->getMessage());
        }
        $this->assertSame('em_conferencia', $volume->refresh()->status);

        $this->expectExceptionMessage('pelo menos 10 caracteres');
        $this->servico->justificar($volume, $gestora, 'curta');
    }

    public function test_com_justificativa_certifica_com_hash_assinatura_e_carimbo(): void
    {
        $volume = $this->volumeEmConferencia('PA-0458-2019');
        $gestora = $this->usuario('gestora');

        $this->servico->justificar($volume, $gestora, 'A folha 86 está em branco no papel e não foi escaneada.');
        $certificado = $this->servico->certificar($volume->refresh(), $gestora);

        $this->assertSame('certificado', $certificado->status);
        $this->assertSame(hash('sha256', '%PDF-1.7 conteúdo do PA-0458-2019'), $certificado->hash_sha256);
        $this->assertNotNull($certificado->carimbo_tempo);
        $this->assertSame('teste', $certificado->assinatura_info['tipo']);
        $this->assertTrue($this->app->make(Assinador::class)->verificar($certificado->hash_sha256, $certificado->assinatura_info));
        $this->assertSame(1, Auditoria::query()->where('acao', 'volume.certificado')->count());
        $this->assertSame(1, Auditoria::query()->where('acao', 'volume.justificado')->count());
    }

    public function test_metadado_do_decreto_vazio_bloqueia_a_certificacao(): void
    {
        $volume = $this->volumeEmConferencia('PA-0512-2020'); // contagem confere
        $volume->update(['meta_genero' => null, 'meta_prazo_guarda' => '']);

        $this->expectExceptionMessage('Volume não certifica com metadado vazio: Gênero, Prazo de guarda.');
        $this->servico->certificar($volume->refresh(), $this->usuario('gestora'));
    }

    public function test_volume_certificado_e_suas_paginas_sao_imutaveis(): void
    {
        $certificado = $this->dossie('PA-0123-2014')->volumes->first();
        $hash = $certificado->hash_sha256;

        foreach ([
            fn () => $certificado->update(['meta_titulo' => 'Outro título']),
            fn () => $certificado->delete(),
            fn () => Pagina::query()->where('volume_id', $certificado->id)->first()->update(['texto_ocr' => 'adulterado']),
            fn () => Pagina::query()->where('volume_id', $certificado->id)->first()->delete(),
            fn () => $certificado->pecas()->first()->update(['titulo' => 'Outra peça']),
            fn () => $this->servico->certificar($certificado, $this->usuario('gestora')),
        ] as $tentativa) {
            try {
                $tentativa();
                $this->fail('Alterou um volume certificado.');
            } catch (RegraArquivistica) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame($hash, Volume::query()->find($certificado->id)->hash_sha256);
    }

    public function test_correcao_de_metadado_vira_nova_versao_e_preserva_a_anterior(): void
    {
        $certificado = $this->dossie('PA-0123-2014')->volumes->first();
        $original = $certificado->meta_assunto;
        $gestora = $this->usuario('gestora');

        $v1 = $this->servico->corrigirMetadado($certificado, $gestora, ['meta_assunto' => 'Reforma e ampliação da Escola Municipal Dom Pedro II'], 'Assunto incompleto na autuação.');
        $v2 = $this->servico->corrigirMetadado($certificado, $gestora, ['meta_genero' => 'Textual e cartográfico'], 'Gênero revisado na conferência.');

        $this->assertSame([1, 2], [$v1->versao, $v2->versao]);
        $this->assertSame('Reforma e ampliação da Escola Municipal Dom Pedro II', $v2->campos['meta_assunto']);
        $this->assertSame($original, $certificado->refresh()->meta_assunto, 'O registro certificado não muda.');
        $this->assertSame(2, MetadadoVersao::query()->where('volume_id', $certificado->id)->count());

        $this->expectException(RegraArquivistica::class);
        $this->servico->corrigirMetadado($certificado, $gestora, ['hash_sha256' => str_repeat('0', 64)], 'Tentativa de trocar o hash.');
    }

    public function test_juntada_cria_volume_novo_sem_tocar_nos_certificados(): void
    {
        $dossie = $this->dossie('PA-0123-2014');
        $antes = $dossie->volumes->map(fn ($v) => [$v->id, $v->hash_sha256, $v->folha_final, (string) $v->updated_at])->all();

        $novo = $this->servico->juntar($dossie, $this->usuario('gestora'), 'Termo aditivo de valor', 4);

        $this->assertSame(3, $novo->numero_volume);
        $this->assertSame([431, 434], [$novo->folha_inicial, $novo->folha_final]);
        $this->assertSame('capturado', $novo->status);
        $this->assertSame($antes, $dossie->volumes()->where('numero_volume', '<', 3)->get()->map(fn ($v) => [$v->id, $v->hash_sha256, $v->folha_final, (string) $v->updated_at])->all());
    }

    public function test_descarte_de_permanente_historico_ou_congelado_e_recusado_e_nada_e_apagado(): void
    {
        $eliminacao = $this->app->make(Eliminacao::class);
        $gestora = $this->usuario('gestora');

        $permanente = $this->dossie('PA-0458-2019'); // 040.3, guarda permanente
        $this->assertNotEmpty($eliminacao->motivosBloqueio($permanente));
        try {
            $permanente->delete();
            $this->fail('Apagou um dossiê permanente.');
        } catch (RegraArquivistica $e) {
            $this->assertStringContainsString('guarda permanente', $e->getMessage());
        }
        try {
            $eliminacao->incluirNaListagem($permanente, $gestora);
            $this->fail('Permanente entrou na listagem de eliminação.');
        } catch (RegraArquivistica) {
            $this->assertSame(1, Auditoria::query()->where('acao', 'descarte.recusado')->count());
        }

        $congelado = $this->dossie('PA-0310-2017'); // 030.2, eliminável
        $congelado->update(['legal_hold' => true]);
        $this->assertContains('o dossiê está congelado (legal hold)', $eliminacao->motivosBloqueio($congelado->refresh()));

        $congelado->update(['legal_hold' => false]);
        $this->assertSame('aguardando_cpad', $eliminacao->incluirNaListagem($congelado->refresh(), $gestora)['situacao']);
        $this->assertNotNull($this->dossie('PA-0310-2017'), 'Incluir na listagem nunca apaga o dossiê.');
        $this->assertSame(1, Auditoria::query()->where('acao', 'descarte.pedido')->count());
    }
}
