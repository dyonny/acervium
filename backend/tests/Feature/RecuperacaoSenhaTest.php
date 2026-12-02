<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Orgao;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/** Recuperação de senha: pedido de link, troca com token e regra de senha forte. */
class RecuperacaoSenhaTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(string $email = 'recupera@teste.exemplo.gov.br'): User
    {
        $orgao = Orgao::query()->firstOrCreate(['sigla' => 'TST'], ['nome' => 'Teste', 'uf' => 'MA']);

        return User::create([
            'name' => 'Recupera', 'email' => $email, 'password' => 'senha-antiga-123',
            'orgao_id' => $orgao->id, 'perfil' => 'consulta', 'fundo_id' => null, 'ativo' => true,
        ]);
    }

    public function test_formulario_de_esqueci_a_senha_abre(): void
    {
        $this->get('/esqueci-senha')->assertOk()->assertSee('Enviar link', false);
    }

    public function test_pedido_de_link_responde_a_mesma_mensagem_para_email_existente_e_inexistente(): void
    {
        Notification::fake();
        $this->usuario();

        $mensagemExistente = $this->post('/esqueci-senha', ['email' => 'recupera@teste.exemplo.gov.br'])
            ->getSession()->get('status');
        $mensagemInexistente = $this->post('/esqueci-senha', ['email' => 'ninguem@teste.exemplo.gov.br'])
            ->getSession()->get('status');

        $this->assertNotNull($mensagemExistente);
        $this->assertSame($mensagemExistente, $mensagemInexistente);
    }

    public function test_link_so_e_enviado_para_email_cadastrado(): void
    {
        Notification::fake();
        $usuario = $this->usuario();

        $this->post('/esqueci-senha', ['email' => 'recupera@teste.exemplo.gov.br']);
        $this->post('/esqueci-senha', ['email' => 'ninguem@teste.exemplo.gov.br']);

        Notification::assertSentTo($usuario, ResetPassword::class);
        Notification::assertCount(1);
    }

    public function test_troca_de_senha_com_token_valido_funciona_e_fica_auditada(): void
    {
        $usuario = $this->usuario();
        $token = Password::broker()->createToken($usuario);

        $this->post('/redefinir-senha', [
            'token' => $token,
            'email' => $usuario->email,
            'password' => 'nova-senha-2027',
            'password_confirmation' => 'nova-senha-2027',
        ])->assertRedirect('/entrar');

        $this->assertTrue(Hash::check('nova-senha-2027', $usuario->fresh()->password));
        $this->assertDatabaseHas('auditoria', ['usuario_id' => $usuario->id, 'acao' => 'senha.redefinida']);
    }

    public function test_token_invalido_nao_troca_a_senha(): void
    {
        $usuario = $this->usuario();

        $this->post('/redefinir-senha', [
            'token' => 'token-que-nao-existe',
            'email' => $usuario->email,
            'password' => 'nova-senha-2027',
            'password_confirmation' => 'nova-senha-2027',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('senha-antiga-123', $usuario->fresh()->password));
    }

    public function test_senha_fraca_e_recusada(): void
    {
        $usuario = $this->usuario();
        $token = Password::broker()->createToken($usuario);

        $this->post('/redefinir-senha', [
            'token' => $token,
            'email' => $usuario->email,
            'password' => '12345',
            'password_confirmation' => '12345',
        ])->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('senha-antiga-123', $usuario->fresh()->password));
    }

    public function test_senha_que_aparece_em_vazamentos_e_recusada(): void
    {
        $usuario = $this->usuario();
        $token = Password::broker()->createToken($usuario);
        $senha = 'Primavera2026';
        $sha1 = strtoupper(sha1($senha));
        // O serviço só recebe os 5 primeiros caracteres do SHA-1 e devolve os sufixos vazados daquele prefixo.
        $this->senhasVazadasCorpo = substr($sha1, 5).":1234\r\nABCDEF0123456789ABCDEF0123456789ABC:1\r\n";

        $this->post('/redefinir-senha', ['token' => $token, 'email' => $usuario->email, 'password' => $senha, 'password_confirmation' => $senha])
            ->assertSessionHasErrors('password');
        $this->assertTrue(Hash::check('senha-antiga-123', $usuario->fresh()->password));
        \Illuminate\Support\Facades\Http::assertSent(fn ($req) => $req->url() === 'https://api.pwnedpasswords.com/range/'.substr($sha1, 0, 5));
        \Illuminate\Support\Facades\Http::assertNotSent(fn ($req) => str_contains($req->url(), $senha) || str_contains($req->url(), $sha1));
    }

    public function test_servico_de_senhas_vazadas_fora_do_ar_nao_trava_a_troca(): void
    {
        $usuario = $this->usuario();
        $token = Password::broker()->createToken($usuario);
        $this->senhasVazadasStatus = 503;

        $this->post('/redefinir-senha', ['token' => $token, 'email' => $usuario->email, 'password' => 'NovaSenha2026x', 'password_confirmation' => 'NovaSenha2026x'])
            ->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('NovaSenha2026x', $usuario->fresh()->password));
    }

    public function test_pedido_de_link_fica_na_auditoria_sem_o_id_do_usuario(): void
    {
        Notification::fake();
        $this->post('/esqueci-senha', ['email' => 'recupera@teste.exemplo.gov.br']);

        $registro = Auditoria::query()->where('acao', 'senha.solicitada')->first();
        $this->assertNotNull($registro);
        $this->assertNull($registro->usuario_id);
    }
}
