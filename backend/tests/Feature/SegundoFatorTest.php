<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Orgao;
use App\Models\User;
use App\Support\SegundoFator;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * Segundo fator (aplicativo autenticador) dos usuários das prefeituras: obrigatório para admin e gestora, opcional
 * para os demais, códigos de recuperação e redefinição pelo admin. Dados fictícios.
 */
class SegundoFatorTest extends TestCase
{
    use RefreshDatabase;

    /** Aqui o login é de verdade: nada de simular o código confirmado. */
    protected bool $simularSegundoFatorConfirmado = false;

    private Orgao $orgao;

    protected function setUp(): void
    {
        parent::setUp();
        $this->orgao = Orgao::create(['nome' => 'Prefeitura de Teste', 'sigla' => 'TST', 'uf' => 'MA']);
    }

    private function usuario(string $perfil, string $email, ?Orgao $orgao = null): User
    {
        return User::create(['name' => ucfirst($perfil), 'email' => $email, 'password' => 'senha-de-teste-123',
            'orgao_id' => ($orgao ?? $this->orgao)->id, 'perfil' => $perfil, 'fundo_id' => null, 'ativo' => true]);
    }

    private function entrarComSenha(User $usuario)
    {
        return $this->post('/entrar', ['email' => $usuario->email, 'password' => 'senha-de-teste-123']);
    }

    /** Cadastra o autenticador pela tela, como a pessoa faz; devolve os códigos de recuperação mostrados. */
    private function cadastrarAutenticador(): array
    {
        $this->get('/conta/seguranca/ativar')->assertOk();
        $segredo = session(SegundoFator::SESSAO_CADASTRO);
        $this->post('/conta/seguranca/ativar', ['codigo' => Totp::codigo($segredo)])->assertRedirect(route('conta.seguranca.codigos'));

        return session('codigos_recuperacao');
    }

    public function test_gestora_sem_autenticador_so_acessa_o_cadastro_ate_terminar(): void
    {
        $gestora = $this->usuario('gestora', 'gestora.2fa@teste.exemplo.gov.br');

        $this->entrarComSenha($gestora)->assertRedirect(route('inicio'));
        $this->get('/')->assertRedirect(route('conta.seguranca.ativar'));
        $this->get('/auditoria')->assertRedirect(route('conta.seguranca.ativar'));
        $this->getJson('/api/dossies')->assertForbidden()->assertJsonPath('message', 'Cadastre o aplicativo autenticador antes de continuar.');

        $tela = $this->get('/conta/seguranca/ativar')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#<img class="qr-autenticador" src="data:image/svg\+xml;base64,[A-Za-z0-9+/=]+"#', $tela);
        $this->assertStringContainsString('O seu perfil exige o segundo fator', $tela);

        $this->post('/conta/seguranca/ativar', ['codigo' => '000000'])->assertSessionHasErrors('codigo');
        $this->assertNull($gestora->fresh()->totp_secret, 'Código errado não liga nada.');

        $segredo = session(SegundoFator::SESSAO_CADASTRO);
        $this->post('/conta/seguranca/ativar', ['codigo' => Totp::codigo($segredo)])->assertRedirect(route('conta.seguranca.codigos'));
        $this->assertSame($segredo, $gestora->fresh()->totp_secret);
        $this->assertCount(8, $gestora->fresh()->codigos_recuperacao);
        $codigos = $this->get('/conta/seguranca/codigos')->assertOk()->getContent();
        $this->assertSame(8, preg_match_all('#<li class="mono">[a-z0-9]{5}-[a-z0-9]{5}</li>#', $codigos));
        $this->get('/conta/seguranca/codigos')->assertRedirect(route('conta.seguranca')); // aparecem uma vez só

        $this->get('/')->assertOk(); // cadastrou nesta sessão: segue usando
        $this->assertSame(1, Auditoria::query()->where('acao', 'segundo_fator.ativado')->count());
    }

    public function test_com_autenticador_o_login_pede_o_codigo_e_o_mesmo_codigo_nao_vale_duas_vezes(): void
    {
        $admin = $this->usuario('admin', 'admin.2fa@teste.exemplo.gov.br');
        $segredo = Totp::novoSegredo();
        SegundoFator::ativar($admin, $segredo);

        $this->entrarComSenha($admin)->assertRedirect(route('entrar.codigo'));
        $this->assertGuest();
        $this->post('/entrar/codigo', ['codigo' => '123456'])->assertSessionHasErrors('codigo');
        $codigo = Totp::codigo($segredo);
        $this->post('/entrar/codigo', ['codigo' => $codigo])->assertRedirect(route('inicio'));
        $this->assertAuthenticatedAs($admin);
        $this->get('/usuarios')->assertOk();

        $this->post('/sair');
        $this->entrarComSenha($admin)->assertRedirect(route('entrar.codigo'));
        $this->post('/entrar/codigo', ['codigo' => $codigo])->assertSessionHasErrors('codigo');
        $this->assertGuest();
    }

    public function test_codigo_de_recuperacao_entra_uma_vez_so(): void
    {
        $gestora = $this->usuario('gestora', 'recupera.2fa@teste.exemplo.gov.br');
        $this->entrarComSenha($gestora);
        $codigos = $this->cadastrarAutenticador();
        $this->post('/sair');

        $this->entrarComSenha($gestora)->assertRedirect(route('entrar.codigo'));
        $this->post('/entrar/codigo', ['codigo' => strtoupper($codigos[3])])->assertRedirect(route('inicio'));
        $this->assertAuthenticatedAs($gestora);
        $this->assertSame(7, SegundoFator::codigosRestantes($gestora->fresh()));
        $this->assertSame(1, Auditoria::query()->where('acao', 'segundo_fator.recuperacao_usada')->count());

        $this->post('/sair');
        $this->entrarComSenha($gestora);
        $this->post('/entrar/codigo', ['codigo' => $codigos[3]])->assertSessionHasErrors('codigo');
        $this->assertGuest();
    }

    public function test_consulta_entra_sem_segundo_fator_e_pode_ligar_e_desligar(): void
    {
        $consulta = $this->usuario('consulta', 'consulta.2fa@teste.exemplo.gov.br');

        $this->entrarComSenha($consulta)->assertRedirect(route('inicio'));
        $this->get('/')->assertOk(); // opcional: sem cadastro obrigatório
        $this->get('/conta/seguranca')->assertOk()->assertSee('Desligado.');

        $this->cadastrarAutenticador();
        $this->assertNotNull($consulta->fresh()->totp_secret);

        $this->post('/conta/seguranca/desativar', ['codigo' => '000000'])->assertSessionHasErrors('codigo');
        $this->post('/conta/seguranca/desativar', ['codigo' => Totp::codigo($consulta->fresh()->totp_secret)])->assertRedirect(route('conta.seguranca'));
        $this->assertNull($consulta->fresh()->totp_secret);
        $this->assertNull($consulta->fresh()->codigos_recuperacao);
    }

    public function test_gestora_nao_desliga_o_segundo_fator(): void
    {
        $gestora = $this->usuario('gestora', 'nao.desliga@teste.exemplo.gov.br');
        $this->entrarComSenha($gestora);
        $this->cadastrarAutenticador();

        $this->post('/conta/seguranca/desativar', ['codigo' => Totp::codigo($gestora->fresh()->totp_secret)])->assertSessionHasErrors('codigo');
        $this->assertNotNull($gestora->fresh()->totp_secret);
    }

    public function test_admin_redefine_o_autenticador_de_outra_pessoa_do_mesmo_orgao(): void
    {
        $admin = $this->usuario('admin', 'admin.redefine@teste.exemplo.gov.br');
        $gestora = $this->usuario('gestora', 'perdeu.celular@teste.exemplo.gov.br');
        SegundoFator::ativar($gestora, Totp::novoSegredo());
        SegundoFator::gerarCodigosDeRecuperacao($gestora);
        $outroOrgao = Orgao::create(['nome' => 'Câmara de Teste', 'sigla' => 'CMT', 'uf' => 'MA']);
        $deFora = $this->usuario('gestora', 'de.fora@teste.exemplo.gov.br', $outroOrgao);
        SegundoFator::ativar($deFora, Totp::novoSegredo());

        $this->actingAs($admin)->withSession([SegundoFator::SESSAO => ['id' => $admin->id, 'em' => time()]]);
        $this->post(route('usuarios.segundo_fator', $gestora))->assertRedirect(route('usuarios.editar', $gestora));
        $this->assertNull($gestora->fresh()->totp_secret);
        $this->assertNull($gestora->fresh()->codigos_recuperacao);
        $this->assertSame(1, Auditoria::query()->where('acao', 'usuario.segundo_fator_redefinido')->count());

        $this->post(route('usuarios.segundo_fator', $deFora))->assertNotFound();
        $this->assertNotNull($deFora->fresh()->totp_secret, 'Usuário de outro órgão não é tocado.');
        $this->post(route('usuarios.segundo_fator', $admin))->assertSessionHasErrors('segundo_fator');
    }

    public function test_sessao_antiga_sem_o_codigo_e_encerrada(): void
    {
        $gestora = $this->usuario('gestora', 'sessao.antiga@teste.exemplo.gov.br');
        SegundoFator::ativar($gestora, Totp::novoSegredo());

        // Sessão aberta antes do segundo fator existir: tem usuário, mas não passou pelo código.
        $this->actingAs($gestora)->get('/')->assertRedirect(route('entrar'));
        $this->assertFalse(Auth::check());
    }
}
