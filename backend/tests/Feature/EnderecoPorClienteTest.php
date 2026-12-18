<?php

namespace Tests\Feature;

use App\Http\Middleware\EhPlataforma;
use App\Models\Orgao;
use App\Models\User;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Endereço próprio do cliente (orgaos.endereco_acesso): no endereço de um órgão só entram usuários dele; quem é
 * de órgão com endereço próprio não entra pelo endereço principal; subdomínio desconhecido responde 404.
 * Nos testes o endereço principal é "localhost" (APP_URL); o do cliente fictício, "ijk.localhost".
 */
class EnderecoPorClienteTest extends TestCase
{
    use RefreshDatabase;

    private const ENDERECO = 'ijk.localhost';

    private const SENHA = 'senha-de-teste-123';

    private Orgao $comEndereco;

    private Orgao $semEndereco;

    protected function setUp(): void
    {
        parent::setUp();
        $this->comEndereco = Orgao::query()->create(['nome' => 'Instituto Fictício de Teste', 'nome_curto' => 'Instituto Fictício', 'sigla' => 'IFT', 'uf' => 'MA', 'tipo' => 'autarquia', 'endereco_acesso' => self::ENDERECO]);
        $this->semEndereco = Orgao::query()->create(['nome' => 'Câmara Fictícia', 'sigla' => 'CMF', 'uf' => 'MA', 'tipo' => 'camara']);
    }

    private function usuarioDe(?Orgao $orgao, string $email, string $perfil = 'consulta'): User
    {
        return User::create(['name' => 'Teste', 'email' => $email, 'password' => self::SENHA, 'orgao_id' => $orgao?->id,
            'perfil' => $perfil, 'fundo_id' => null, 'ativo' => true]);
    }

    private function entrarEm(string $host, User $usuario): \Illuminate\Testing\TestResponse
    {
        return $this->post('http://'.$host.'/entrar', ['email' => $usuario->email, 'password' => self::SENHA]);
    }

    public function test_usuario_do_orgao_entra_pelo_endereco_do_orgao(): void
    {
        $usuario = $this->usuarioDe($this->comEndereco, 'servidor@ift.exemplo.gov.br');

        $this->entrarEm(self::ENDERECO, $usuario)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($usuario);
    }

    public function test_endereco_do_orgao_recusa_usuario_de_outro_orgao(): void
    {
        $deFora = $this->usuarioDe($this->semEndereco, 'servidor@cmf.exemplo.gov.br');

        $this->entrarEm(self::ENDERECO, $deFora)->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_endereco_do_orgao_recusa_a_equipe_da_plataforma(): void
    {
        $equipe = $this->usuarioDe(null, 'equipe@teste.exemplo.gov.br', 'plataforma');
        $equipe->forceFill(['totp_secret' => Totp::novoSegredo()])->save();

        $this->entrarEm(self::ENDERECO, $equipe)->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertNull(session(\App\Http\Controllers\AuthController::SESSAO_PENDENTE), 'Não pode nem chegar à etapa do código.');
    }

    public function test_usuario_de_orgao_com_endereco_nao_entra_pelo_endereco_principal(): void
    {
        $usuario = $this->usuarioDe($this->comEndereco, 'servidor@ift.exemplo.gov.br');

        $this->entrarEm('localhost', $usuario)->assertSessionHasErrors(['email' => 'Entre pelo endereço do seu órgão: http://'.self::ENDERECO.'/entrar']);
        $this->assertGuest();
    }

    public function test_orgao_sem_endereco_continua_entrando_pelo_endereco_principal(): void
    {
        $usuario = $this->usuarioDe($this->semEndereco, 'servidor@cmf.exemplo.gov.br');

        $this->entrarEm('localhost', $usuario)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($usuario);
    }

    public function test_subdominio_que_nao_e_de_nenhum_cliente_responde_404(): void
    {
        $this->get('http://desconhecido.localhost/entrar')->assertNotFound();
    }

    public function test_tela_de_entrada_do_endereco_mostra_o_orgao_e_a_raiz_leva_ao_login(): void
    {
        $this->get('http://'.self::ENDERECO.'/entrar')->assertOk()->assertSee('Instituto Fictício');
        $this->get('http://localhost/entrar')->assertOk()->assertDontSee('Instituto Fictício');
        $this->get('http://'.self::ENDERECO.'/')->assertRedirect('http://'.self::ENDERECO.'/entrar');
    }

    public function test_sessao_de_outro_orgao_no_endereco_e_encerrada(): void
    {
        $deFora = $this->usuarioDe($this->semEndereco, 'servidor@cmf.exemplo.gov.br');

        $this->actingAs($deFora)->get('http://'.self::ENDERECO.'/')->assertRedirect('http://'.self::ENDERECO.'/entrar');
        $this->assertGuest();
    }

    public function test_painel_da_plataforma_nao_abre_no_endereco_do_cliente(): void
    {
        $this->get('http://'.self::ENDERECO.'/plataforma')->assertNotFound();
    }

    public function test_cadastro_normaliza_e_recusa_endereco_repetido_ou_principal(): void
    {
        $equipe = $this->usuarioDe(null, 'equipe@teste.exemplo.gov.br', 'plataforma');
        $naPlataforma = fn () => $this->actingAs($equipe)->withSession([EhPlataforma::SESSAO_SEGUNDO_FATOR => ['id' => $equipe->id, 'em' => time()]]);
        $base = ['nome' => 'Prefeitura Fictícia', 'tipo' => 'prefeitura', 'uf' => 'MA'];

        $naPlataforma()->post('/plataforma/clientes', $base + ['sigla' => 'PF1', 'endereco_acesso' => self::ENDERECO])->assertSessionHasErrors('endereco_acesso');
        $naPlataforma()->post('/plataforma/clientes', $base + ['sigla' => 'PF2', 'endereco_acesso' => 'www.localhost'])->assertSessionHasErrors('endereco_acesso');

        $naPlataforma()->post('/plataforma/clientes', $base + ['sigla' => 'PF3', 'endereco_acesso' => 'HTTPS://PF3.Localhost/'])->assertSessionHasNoErrors();
        $this->assertSame('pf3.localhost', Orgao::query()->where('sigla', 'PF3')->value('endereco_acesso'));

        $naPlataforma()->post('/plataforma/clientes', $base + ['sigla' => 'PF4', 'endereco_acesso' => ''])->assertSessionHasNoErrors();
        $naPlataforma()->post('/plataforma/clientes', $base + ['sigla' => 'PF5'])->assertSessionHasNoErrors();
        $this->assertNull(Orgao::query()->where('sigla', 'PF4')->value('endereco_acesso'));
    }
}
