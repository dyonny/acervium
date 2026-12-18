<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/** Mensagens de validação em português (lang/pt_BR/validation.php), com o nome do campo traduzido. */
class MensagensPortuguesTest extends TestCase
{
    public function test_mensagens_saem_em_portugues_com_o_nome_do_campo(): void
    {
        App::setLocale('pt_BR');
        $v = Validator::make(['assunto' => '', 'destinacao' => 'talvez'], ['assunto' => 'required', 'destinacao' => 'in:eliminacao,guarda_permanente']);

        $this->assertSame('O campo assunto está vazio: preencha-o para continuar.', $v->errors()->first('assunto'));
        $this->assertSame('O valor escolhido em destinação não é válido: escolha uma das opções da lista.', $v->errors()->first('destinacao'));
    }

    public function test_classe_superior_inexistente_explica_o_que_fazer(): void
    {
        App::setLocale('pt_BR');

        $this->assertStringStartsWith('A classe superior informada não está cadastrada', __('validation.custom.pai.exists'));
    }
}
