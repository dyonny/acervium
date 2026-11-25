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
    private function simularFalhas(string $email, int $quantidade): void
    {
        for ($i = 0; $i < $quantidade; $i++) {
            RateLimiter::hit(AuthController::chaveBloqueio($email), AuthController::JANELA_BLOQUEIO);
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

        $this->assertFalse(RateLimiter::tooManyAttempts(AuthController::chaveBloqueio($usuario->email), AuthController::MAX_FALHAS));
    }
}
