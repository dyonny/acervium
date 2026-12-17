<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Faixa "Demonstração – dados fictícios": aparece por padrão e some com ACERVIUM_DEMONSTRACAO=false
 * (config acervium.demonstracao), para o sistema em produção com cliente real.
 */
class FaixaDemonstracaoTest extends TestCase
{
    use RefreshDatabase;

    private const FAIXA = 'Demonstração – dados fictícios';

    public function test_faixa_aparece_por_padrao_na_tela_de_entrada(): void
    {
        $this->get('/entrar')->assertOk()->assertSee(self::FAIXA);
    }

    public function test_faixa_some_quando_a_demonstracao_esta_desligada(): void
    {
        config(['acervium.demonstracao' => false]);

        $this->get('/entrar')->assertOk()->assertDontSee(self::FAIXA);
        $this->get('/esqueci-senha')->assertOk()->assertDontSee(self::FAIXA);
    }
}
