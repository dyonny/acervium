<?php

namespace Tests\Feature;

use App\Models\Orgao;
use App\Models\User;
use App\Support\Ativo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * CSS e JS com a versão do conteúdo no endereço (?v=), para o cache do Nginx (1 ano) e da Cloudflare não entregar
 * arquivo antigo depois de um deploy (aconteceu com o site.css em 1º/12/2026).
 */
class ArquivosEstaticosTest extends TestCase
{
    use RefreshDatabase;

    public function test_endereco_leva_o_hash_do_conteudo_e_muda_quando_o_arquivo_muda(): void
    {
        $this->assertSame(asset('css/site.css').'?v='.substr(md5_file(public_path('css/site.css')), 0, 10), Ativo::url('css/site.css'));
        $this->assertSame(asset('nao-existe.css'), Ativo::url('nao-existe.css'), 'Arquivo que não existe sai sem versão.');

        $arquivo = public_path('teste-ativo-'.uniqid().'.css');
        try {
            file_put_contents($arquivo, 'body { color: red; }');
            $antes = Ativo::url(basename($arquivo));
            Ativo::esquecer();
            file_put_contents($arquivo, 'body { color: blue; }');
            $this->assertNotSame($antes, Ativo::url(basename($arquivo)));
        } finally {
            @unlink($arquivo);
            Ativo::esquecer();
        }
    }

    public function test_paginas_carregam_css_e_js_locais_sempre_com_versao(): void
    {
        $orgao = Orgao::create(['nome' => 'Prefeitura de Teste', 'sigla' => 'TST', 'uf' => 'MA']);
        $usuario = User::create([
            'name' => 'Admin', 'email' => 'admin.estaticos@teste.exemplo.gov.br', 'password' => 'senha-de-teste-123',
            'orgao_id' => $orgao->id, 'perfil' => 'admin', 'fundo_id' => null, 'ativo' => true,
        ]);

        $paginas = ['/' => $this->get('/'), '/entrar' => $this->get('/entrar'), '/privacidade' => $this->get('/privacidade')];
        $paginas['/auditoria (conectado)'] = $this->actingAs($usuario)->get('/auditoria');

        foreach ($paginas as $nome => $resposta) {
            $html = $resposta->assertOk()->getContent();
            preg_match_all('#(?:href|src)="([^"]+\.(?:css|js)(?:\?[^"]*)?)"#', $html, $m);
            $this->assertNotEmpty($m[1], $nome);
            foreach ($m[1] as $url) {
                $this->assertMatchesRegularExpression('#\?v=[0-9a-f]{10}$#', $url, "$nome: $url sem versão");
            }
        }
    }
}
