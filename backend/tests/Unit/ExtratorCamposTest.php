<?php

namespace Tests\Unit;

use App\Servicos\Captura\ExtratorCampos;
use PHPUnit\Framework\TestCase;

/** Leitura dos campos a partir do texto do OCR (regras, sem IA). */
class ExtratorCamposTest extends TestCase
{
    private function extrair(array $paginas, array $classes = []): array
    {
        return (new ExtratorCampos)->extrair($paginas, collect(array_map(fn ($c) => (object) $c, $classes)));
    }

    public function test_capa_de_processo_rotulada(): void
    {
        $s = $this->extrair(["PROCESSO ADMINISTRATIVO Nº 1.234/2019\nInteressado: João Pereira\nAssunto: Licença para construção\nSão Luís, 5 de maio de 2019"]);

        $this->assertSame('processo', $s['natureza']['valor']);
        $this->assertSame('1.234/2019', $s['numero']['valor']);
        $this->assertSame(['valor' => 2019, 'nivel' => 'alto', 'fonte' => 'ano no número do processo'], $s['ano']);
        $this->assertSame('João Pereira', $s['interessado']['valor']);
        $this->assertSame('Licença para construção', $s['assunto']['valor']);
        $this->assertSame('05/05/2019', $s['data_producao']['valor']);
        $this->assertSame(1, $s['folhas']['valor']);
    }

    public function test_documento_avulso_numerado_e_tipo_documental(): void
    {
        $s = $this->extrair(["Ofício nº 45/2021 - GAB\nSenhor Secretário, encaminhamos o relatório anual.\n10/02/2021"]);

        $this->assertSame('documento_avulso', $s['natureza']['valor']);
        $this->assertSame('45/2021', $s['numero']['valor']);
        $this->assertSame('Ofício', $s['tipo_documental']['valor']);
        $this->assertSame('10/02/2021', $s['data_producao']['valor']);
        $this->assertSame('baixo', $s['assunto']['nivel'], 'sem "Assunto:" vira palpite pela primeira linha');
    }

    public function test_dado_de_saude_e_classe_parecida(): void
    {
        $s = $this->extrair(['Prontuário do paciente. Atestado médico. Servidor afastado. Licença saúde.'], [
            ['id' => 7, 'codigo' => '020.1', 'nome' => 'Assentamento funcional'],
            ['id' => 9, 'codigo' => '023.2', 'nome' => 'Licença para tratamento de saúde'],
        ]);

        $this->assertTrue($s['contem_dado_saude']['valor']);
        $this->assertSame(9, $s['classe_id']['valor']);
        $this->assertSame('baixo', $s['classe_id']['nivel']);
    }

    public function test_texto_vazio_nao_inventa_campo(): void
    {
        $this->assertSame(['folhas'], array_keys($this->extrair([''])));
    }

    public function test_data_futura_nao_vira_data_do_original(): void
    {
        $this->assertSame('03/04/2020', $this->extrair(['Vencimento 01/01/2999. Emitido em 03/04/2020.'])['data_producao']['valor']);
    }
}
