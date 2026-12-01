<?php

namespace Tests\Unit;

use App\Support\Totp;
use PHPUnit\Framework\TestCase;

/** Segundo fator da equipe da plataforma: vetores oficiais da RFC 6238 (SHA-1) e regras de conferência. */
class TotpTest extends TestCase
{
    public function test_vetores_da_rfc_6238(): void
    {
        $chave = '12345678901234567890';
        foreach ([59 => '94287082', 1111111109 => '07081804', 1111111111 => '14050471', 1234567890 => '89005924', 2000000000 => '69279037'] as $t => $esperado) {
            $this->assertSame($esperado, Totp::hotp($chave, intdiv($t, 30), 8), "T = {$t}");
        }
    }

    public function test_base32_ida_e_volta_e_codigo_de_6_digitos(): void
    {
        $segredo = Totp::novoSegredo();
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $segredo);
        $this->assertSame(20, strlen(Totp::deBase32($segredo)));
        $this->assertSame('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', Totp::base32('12345678901234567890'));
        $this->assertSame('287082', Totp::codigo('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 59));
    }

    public function test_confere_aceita_um_passo_de_folga_e_recusa_o_resto(): void
    {
        $s = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        $agora = 1234567890;
        $this->assertTrue(Totp::confere($s, Totp::codigo($s, $agora), $agora));
        $this->assertTrue(Totp::confere($s, Totp::codigo($s, $agora - 30), $agora), 'Relógio do celular 30 s atrasado.');
        $this->assertFalse(Totp::confere($s, Totp::codigo($s, $agora - 90), $agora), 'Código de 90 s atrás não vale.');
        $this->assertFalse(Totp::confere($s, 'abc123', $agora));
        $this->assertFalse(Totp::confere($s, '12345', $agora));
        $this->assertStringStartsWith('otpauth://totp/Acervium%3Aequipe%40exemplo.gov.br?secret='.$s, Totp::uri($s, 'equipe@exemplo.gov.br'));
    }
}
