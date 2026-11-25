<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Páginas públicas: sem sessão, sob a CSP estrita da aplicação, sem script ou estilo inline. */
class PaginasPublicasTest extends TestCase
{
    /** @return array<string, array{string, string}> */
    public static function paginas(): array
    {
        return [
            'apresentação' => ['/apresentacao', 'Acervium: acervo público digital'],
            'privacidade' => ['/privacidade', 'Política de privacidade'],
            'prazos da LAI' => ['/termos-lai', 'Prazos e base legal da LAI'],
        ];
    }

    #[DataProvider('paginas')]
    public function test_pagina_publica_responde_200_sem_sessao_e_com_csp_estrita(string $url, string $trecho): void
    {
        $resposta = $this->get($url)->assertOk()->assertSee($trecho, false);

        $csp = $resposta->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("script-src 'self'", $csp);
        $this->assertStringContainsString("style-src 'self'", $csp);
        $this->assertStringNotContainsString('unsafe-inline', $csp);
    }

    #[DataProvider('paginas')]
    public function test_pagina_publica_nao_tem_script_nem_estilo_inline(string $url): void
    {
        $html = $this->get($url)->getContent();

        $this->assertDoesNotMatchRegularExpression('/<script(?![^>]*\ssrc=)/i', $html);
        $this->assertDoesNotMatchRegularExpression('/<style[\s>]/i', $html);
        $this->assertDoesNotMatchRegularExpression('/\sstyle\s*=/i', $html);
    }

    public function test_rodape_mostra_versao_e_links_das_paginas_publicas(): void
    {
        $this->get('/apresentacao')
            ->assertSee('Acervium versão 4.0.0', false)
            ->assertSee('href="'.url('/apresentacao').'"', false)
            ->assertSee('href="'.url('/privacidade').'"', false)
            ->assertSee('href="'.url('/termos-lai').'"', false);
    }

    public function test_rodape_da_aplicacao_mostra_a_versao_sem_prototipo(): void
    {
        $this->get('/entrar')
            ->assertOk()
            ->assertSee('Acervium versão 4.0.0', false)
            ->assertDontSee('Protótipo de teste');
    }

    public function test_contatos_nao_definidos_aparecem_como_placeholder(): void
    {
        $this->get('/apresentacao')->assertSee('[CONTATO A DEFINIR]', false);
        $this->get('/privacidade')->assertSee('[CONTATO A DEFINIR]', false);
        $this->get('/termos-lai')->assertSee('[CONTATO A DEFINIR]', false);
    }
}
