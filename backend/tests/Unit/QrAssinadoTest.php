<?php

namespace Tests\Unit;

use App\Support\QrAssinado;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/** QR das capas (seção 6): mesmo formato e mesmo vetor do worker Python (worker/ocr/tests/test_ocr.py). */
class QrAssinadoTest extends TestCase
{
    private const CHAVE = 'chave-de-teste';

    private const TOKEN = 'acv1.eyJ0IjoiY3giLCJpZCI6IkNYLUEwMDEtUk9TIn0.20395cb844904637';

    public function test_vetor_compartilhado_com_o_worker_python(): void
    {
        $this->assertSame(self::TOKEN, QrAssinado::assinar(['t' => 'cx', 'id' => 'CX-A001-ROS'], self::CHAVE));
        $this->assertSame(['t' => 'cx', 'id' => 'CX-A001-ROS'], QrAssinado::verificar(self::TOKEN, self::CHAVE));
    }

    public function test_qr_forjado_ou_de_outra_chave_e_recusado(): void
    {
        $forjado = 'acv1.'.explode('.', QrAssinado::assinar(['t' => 'cx', 'id' => 'CX-Z999-ROS'], self::CHAVE))[1].'.20395cb844904637';
        foreach ([$forjado, QrAssinado::assinar(['t' => 'cx'], 'outra-chave-123'), 'acv1.xxx', 'texto'] as $invalido) {
            try {
                QrAssinado::verificar($invalido, self::CHAVE);
                $this->fail('QR inválido aceito: '.$invalido);
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_sem_chave_configurada_nao_assina(): void
    {
        $this->expectException(InvalidArgumentException::class);
        QrAssinado::assinar(['t' => 'cx'], '');
    }
}
