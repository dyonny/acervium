<?php

namespace Tests\Feature;

use App\Http\Controllers\AuthController;
use App\Models\Orgao;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/** Bloqueio de login por excesso de falhas, por e-mail, por 15 minutos. */
class BloqueioContaTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(string $email): User
    {
        $orgao = Orgao::query()->firstOrCreate(['sigla' => 'TST'], ['nome' => 'Teste', 'uf' => 'MA']);

        return User::create([
            'name' => 'Bloqueio', 'email' => $email, 'password' => 'senha-de-teste-123',
            'orgao_id' => $orgao->id, 'perfil' => 'consulta', 'fundo_id' => null, 'ativo' => true,
        ]);
    }

    /** Simula as falhas seguidas que levam ao bloqueio, sem depender do limite por minuto. */
    private function simularFalhas(string $email, int $quantidade, string $ip = '127.0.0.1'): void
    {
        for ($i = 0; $i < $quantidade; $i++) {
            RateLimiter::hit(AuthController::chaveBloqueio($email, $ip), AuthController::JANELA_BLOQUEIO);
        }
    }

    public function test_conta_bloqueada_nao_entra_mesmo_com_senha_certa(): void
    {
        $usuario = $this->usuario('bloqueado@teste.exemplo.gov.br');
        $this->simularFalhas($usuario->email, AuthController::MAX_FALHAS);

        $this->post('/entrar', ['email' => $usuario->email, 'password' => 'senha-de-teste-123'])
            ->assertSessionHasErrors(['email']);

        $this->assertFalse(Auth::check());
        $this->assertDatabaseHas('auditoria', ['acao' => 'login.bloqueado_por_falhas']);
    }

    public function test_bloqueio_nao_revela_se_o_email_existe(): void
    {
        $this->simularFalhas('inexistente@teste.exemplo.gov.br', AuthController::MAX_FALHAS);

        $this->post('/entrar', ['email' => 'inexistente@teste.exemplo.gov.br', 'password' => 'x'])
            ->assertSessionHasErrors(['email']);

        $this->assertStringContainsString('bloqueada', session('errors')->first('email'));
    }

    public function test_bloqueio_vale_so_para_o_email_afetado(): void
    {
        $afetado = $this->usuario('afetado@teste.exemplo.gov.br');
        $outro = $this->usuario('outro@teste.exemplo.gov.br');
        $this->simularFalhas($afetado->email, AuthController::MAX_FALHAS);

        $this->post('/entrar', ['email' => $outro->email, 'password' => 'senha-de-teste-123'])
            ->assertRedirect();

        $this->assertTrue(Auth::check());
    }

    public function test_login_bem_sucedido_zera_as_falhas(): void
    {
        $usuario = $this->usuario('zera@teste.exemplo.gov.br');
        $this->simularFalhas($usuario->email, AuthController::MAX_FALHAS - 1);

        $this->post('/entrar', ['email' => $usuario->email, 'password' => 'senha-de-teste-123'])
            ->assertRedirect();

        $this->assertFalse(RateLimiter::tooManyAttempts(AuthController::chaveBloqueio($usuario->email, '127.0.0.1'), AuthController::MAX_FALHAS));
    }

    public function test_falhas_vindas_de_outro_ip_nao_travam_a_conta_do_dono(): void
    {
        $usuario = $this->usuario('dono@teste.exemplo.gov.br');
        // Alguém, de outro IP, erra a senha dele de propósito até bloquear.
        $this->simularFalhas($usuario->email, AuthController::MAX_FALHAS, '203.0.113.9');

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->post('/entrar', ['email' => $usuario->email, 'password' => 'senha-de-teste-123'])->assertSessionHasErrors(['email']);
        $this->assertFalse(Auth::check(), 'O IP que errou fica bloqueado.');

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->post('/entrar', ['email' => $usuario->email, 'password' => 'senha-de-teste-123'])->assertRedirect();
        $this->assertTrue(Auth::check(), 'O dono, de outro lugar, entra normalmente.');
    }

    public function test_ataque_espalhado_por_muitos_ips_trava_o_email_em_qualquer_lugar(): void
    {
        $usuario = $this->usuario('alvo@teste.exemplo.gov.br');
        // Falhas de verdade, cada uma de um IP diferente (nenhum IP chega ao limite de 5).
        for ($i = 1; $i <= AuthController::MAX_FALHAS_EMAIL; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.20.0.'.$i])
                ->post('/entrar', ['email' => $usuario->email, 'password' => 'errada-'.$i])->assertSessionHasErrors(['email']);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.8'])
            ->post('/entrar', ['email' => $usuario->email, 'password' => 'senha-de-teste-123'])
            ->assertSessionHasErrors(['email' => 'Conta temporariamente bloqueada por excesso de tentativas. Tente de novo em 60 min.']);
        $this->assertFalse(Auth::check());
    }
}
