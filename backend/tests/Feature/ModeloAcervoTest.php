<?php

namespace Tests\Feature;

use App\Exceptions\RegraArquivistica;
use App\Models\ConfiguracaoOrgao;
use App\Models\Fundo;
use App\Models\Lote;
use App\Models\Pagina;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AcervoDeDemonstracao;
use Tests\TestCase;

/**
 * Modelo de dados da especificação (seção 4; decisões D3 e D4): dossiê › volume › peça › página,
 * numeração igual ao papel com verso em branco registrado, lote como unidade de trabalho com modo
 * de separação imutável, configuração padrão do órgão.
 */
class ModeloAcervoTest extends TestCase
{
    use AcervoDeDemonstracao;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->semearAcervo();
    }

    public function test_processo_tem_volumes_pecas_e_paginas_numeradas_como_o_papel(): void
    {
        $processo = $this->dossie('PA-0123-2014');

        $this->assertSame('processo', $processo->natureza);
        $this->assertSame([1, 2], $processo->volumes->pluck('numero_volume')->all());

        $v1 = $processo->volumes->first();
        $this->assertSame(230, $v1->folhas_declaradas);
        $this->assertSame('certificado', $v1->status);
        $this->assertSame([], $v1->metadadosVazios(), 'Volume certificado precisa ter os 13 metadados do Decreto.');
        $this->assertSame('Projeto básico', $v1->pecas()->where('pagina_inicial', 5)->value('titulo'));

        // Verso em branco: registrado sem imagem, sem pular numeração.
        $versoBranco = Pagina::query()->where('volume_id', $v1->id)->where('numero_folha', 10)->where('lado', 'verso')->first();
        $this->assertTrue($versoBranco->verso_em_branco);
        $this->assertNull($versoBranco->ordem_no_pdf);
        $this->assertSame('fl. 10 v.', $versoBranco->rotuloFolha());

        // Planta na posição original, com o perfil do Anexo I.
        $planta = Pagina::query()->where('volume_id', $v1->id)->where('numero_folha', 39)->first();
        $this->assertSame('planta', $planta->perfil_imagem);
        $this->assertSame(39, $planta->numero_folha);
    }

    public function test_lote_nao_troca_o_modo_de_separacao_depois_da_abertura(): void
    {
        $fundo = Fundo::query()->where('sigla', 'SEFIN')->firstOrFail();
        $lote = Lote::query()->create(['codigo' => 'L-9001', 'modo_separacao' => 'separadores', 'fundo_id' => $fundo->id, 'ano_inicial' => 2017, 'ano_final' => 2019]);

        $this->expectException(RegraArquivistica::class);
        $lote->update(['modo_separacao' => 'ia']);
    }

    public function test_lote_recusa_faixa_de_anos_invertida(): void
    {
        $fundo = Fundo::query()->where('sigla', 'SEFIN')->firstOrFail();

        $this->expectException(RegraArquivistica::class);
        Lote::query()->create(['codigo' => 'L-9002', 'modo_separacao' => 'separadores', 'fundo_id' => $fundo->id, 'ano_inicial' => 2020, 'ano_final' => 2018]);
    }

    public function test_orgao_comeca_no_modelo_hibrido_com_ia_desligada(): void
    {
        $config = ConfiguracaoOrgao::query()->firstOrFail();

        $this->assertSame('hybrid', $config->organization_model);
        $this->assertSame(['secretaria', 'classe', 'ano'], $config->niveisDaArvore());
        $this->assertFalse($config->moduloLigado('classificacao_api'));
        $this->assertContains('sigiloso', $config->nuncaSai());
        $this->assertContains('saude', $config->nuncaSai());
    }
}
