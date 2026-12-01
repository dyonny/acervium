<?php

namespace Tests\Unit;

use App\Servicos\Ocr\AssinaturaOcr;
use PHPUnit\Framework\TestCase;

/** Mesmos vetores do worker Python (worker/ocr/tests/test_ocr.py, SegurancaTest). */
class AssinaturaOcrTest extends TestCase
{
    public function test_vetores_compartilhados_com_o_worker(): void
    {
        $a = new AssinaturaOcr('chave-ocr-de-teste-123');

        $pedido = $a->assinarPedido(['volume_id' => 7, 'entrada' => '/dados/bruto/7.pdf', 'saida' => '/dados/pdfa/7.pdf', 'idioma' => 'por']);
        $this->assertSame('542bae28d3e100bc65177ec9dcc7544447f19247b74b0b03c0de595d562228dc', $pedido['assinatura']);

        $resultado = ['volume_id' => 7, 'ok' => true, 'paginas' => [['texto' => 'Folha um'], ['texto' => 'Folha dois']],
            'assinatura' => '8bc347935e2904bd368fc8f065749181df127f93c96a0f72214998a484c781b8'];
        $this->assertTrue($a->resultadoValido($resultado));
        $resultado['paginas'][1]['texto'] = 'Folha dois alterada';
        $this->assertFalse($a->resultadoValido($resultado));
    }

    public function test_chave_curta_e_recusada(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new AssinaturaOcr('curta');
    }
}
