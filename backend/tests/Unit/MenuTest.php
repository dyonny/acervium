<?php

namespace Tests\Unit;

use App\Models\User;
use App\Support\Menu;
use Tests\TestCase;

/** Regra do menu por perfil, sem banco. Sobe a aplicação para ler config/acervium.php e as rotas. */
class MenuTest extends TestCase
{
    private function usuario(string $perfil, bool $ativo = true): User
    {
        $usuario = new User(['perfil' => $perfil]);
        $usuario->ativo = $ativo;

        return $usuario;
    }

    private function chaves(array $itens): array
    {
        return array_column($itens, 'chave');
    }

    public function test_gestora_recebe_acervo_auditoria_leitura_de_caixa_e_prototipo_nessa_ordem(): void
    {
        $itens = Menu::para($this->usuario('gestora'), 'qualquer');

        $this->assertSame(['painel', 'acervo', 'captura', 'conferencia', 'estrutura', 'auditoria', 'gestao', 'lai', 'campo', 'prototipo'], $this->chaves($itens));
    }

    public function test_admin_recebe_todos_os_itens(): void
    {
        $this->assertSame(['painel', 'acervo', 'captura', 'conferencia', 'estrutura', 'auditoria', 'usuarios', 'meu_contrato', 'gestao', 'lai', 'campo', 'prototipo'], $this->chaves(Menu::para($this->usuario('admin'), 'x')));
    }

    public function test_perfis_comuns_recebem_so_o_acervo(): void
    {
        // Ouvidoria cuida dos pedidos LAI.
        $this->assertSame(['painel', 'acervo', 'lai'], $this->chaves(Menu::para($this->usuario('ouvidoria'), 'x')));
        // Gestora presa a uma secretaria não recebe a gestão do contrato (que cruza todas as secretarias).
        $deSecretaria = $this->usuario('gestora');
        $deSecretaria->fundo_id = 5;
        $this->assertSame(['painel', 'acervo', 'captura', 'conferencia', 'auditoria', 'lai', 'campo', 'prototipo'], $this->chaves(Menu::para($deSecretaria, 'x')));
        $this->assertFalse(Menu::permite($deSecretaria, 'gestao'));
        foreach (['comissao', 'consulta'] as $perfil) {
            $this->assertSame(['painel', 'acervo'], $this->chaves(Menu::para($this->usuario($perfil), 'x')), $perfil);
        }
        // Operador também lê o QR da caixa pelo celular (seção 13, item 13).
        $this->assertSame(['painel', 'acervo', 'captura', 'conferencia', 'campo'], $this->chaves(Menu::para($this->usuario('operador'), 'x')));
    }

    public function test_usuario_inativo_nao_recebe_menu_nem_permissao(): void
    {
        $admin = $this->usuario('admin', false);

        $this->assertSame([], Menu::para($admin, '/'));
        $this->assertFalse(Menu::permite($admin, 'usuarios'));
    }

    public function test_permite_confere_a_chave_e_o_perfil(): void
    {
        $this->assertTrue(Menu::permite($this->usuario('auditor'), 'auditoria'));
        $this->assertFalse(Menu::permite($this->usuario('auditor'), 'usuarios'));
        $this->assertFalse(Menu::permite($this->usuario('gestora'), 'usuarios'));
        $this->assertTrue(Menu::permite($this->usuario('admin'), 'usuarios'));
    }

    public function test_chave_inexistente_nao_e_permitida(): void
    {
        $this->assertFalse(Menu::permite($this->usuario('admin'), 'inexistente'));
    }

    public function test_marca_o_item_da_pagina_atual(): void
    {
        $itens = Menu::para($this->usuario('admin'), '/auditoria');

        $atuais = array_column(array_filter($itens, fn ($i) => $i['atual']), 'chave');
        $this->assertSame(['auditoria'], $atuais);
    }

    public function test_raiz_marca_o_acervo_como_atual(): void
    {
        $itens = Menu::para($this->usuario('consulta'), '/');

        // O Painel vem primeiro no menu; a raiz continua sendo o Acervo.
        $this->assertFalse($itens[0]['atual']);
        $this->assertSame('painel', $itens[0]['chave']);
        $this->assertSame(route('painel'), $itens[0]['url']);
        $this->assertTrue($itens[1]['atual']);
        $this->assertSame('acervo', $itens[1]['chave']);
    }

    public function test_urls_dos_itens_apontam_para_as_rotas_e_o_caminho_do_prototipo(): void
    {
        $itens = Menu::para($this->usuario('gestora'), '/');

        $this->assertSame(route('digitalizacao'), $itens[2]['url']);
        $this->assertSame(route('digitalizacao.conferencia'), $itens[3]['url']);
        $this->assertSame(route('estrutura'), $itens[4]['url']);
        $this->assertSame(route('auditoria'), $itens[5]['url']);
        $this->assertSame(route('gestao'), $itens[6]['url']);
        $this->assertSame(route('campo'), $itens[8]['url']);
        $this->assertSame(url('/prototipo'), $itens[9]['url']);
    }
}
