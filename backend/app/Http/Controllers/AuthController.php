<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use App\Http\Middleware\EhPlataforma;
use App\Models\User;
use App\Support\OrgaoAtual;
use App\Support\SegundoFator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthController extends Controller
{
    /** Falhas seguidas que bloqueiam o e-mail. */
    public const MAX_FALHAS = 5;

    /** Segundos de bloqueio após a última falha (15 minutos). */
    public const JANELA_BLOQUEIO = 900;

    /** Sessão com o usuário da plataforma que acertou a senha e ainda precisa do código do autenticador. */
    public const SESSAO_PENDENTE = 'login.segundo_fator_pendente';

    public static function chaveBloqueio(string $email): string
    {
        return 'login-bloqueio:'.mb_strtolower(trim($email));
    }

    public function mostrarEntrar(): View
    {
        return view('auth.entrar');
    }

    public function entrar(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'email' => ['required', 'string', 'email', 'max:190'],
            'password' => ['required', 'string', 'max:200'],
        ]);

        $ip = $request->ip();
        $agente = $request->userAgent();
        $chave = self::chaveBloqueio($dados['email']);

        // Bloqueio por e-mail: vale para cadastrado e não cadastrado, então não revela quem tem conta.
        if (RateLimiter::tooManyAttempts($chave, self::MAX_FALHAS)) {
            $minutos = (int) ceil(RateLimiter::availableIn($chave) / 60);
            if (Cache::add('auditoria:login-bloqueado:'.sha1(mb_strtolower($dados['email'])), true, self::JANELA_BLOQUEIO)) {
                Auditoria::registrar(null, 'login.bloqueado_por_falhas', null, [], $ip, $agente, \App\Models\User::query()->where('email', $dados['email'])->value('orgao_id'));
            }

            throw ValidationException::withMessages([
                'email' => "Conta temporariamente bloqueada por excesso de tentativas. Tente de novo em {$minutos} min.",
            ]);
        }

        if (! Auth::attempt(['email' => $dados['email'], 'password' => $dados['password']])) {
            RateLimiter::hit($chave, self::JANELA_BLOQUEIO);
            // E-mail de usuário conhecido: a falha vai para a trilha do órgão dele (o admin vê tentativas contra as contas).
            // Um registro por minuto por e-mail: tentativas em massa não enchem a trilha (que não se apaga).
            if (Cache::add('auditoria:login-falha:'.sha1(mb_strtolower($dados['email'])), true, 60)) {
                Auditoria::registrar(null, 'login.falha', null, ['email_informado' => mb_substr($dados['email'], 0, 190)], $ip, $agente, \App\Models\User::query()->where('email', $dados['email'])->value('orgao_id'));
            }

            // Mensagem genérica: não revela se o e-mail existe.
            throw ValidationException::withMessages(['email' => 'Usuário ou senha inválidos.']);
        }

        RateLimiter::clear($chave);

        $usuario = $request->user();

        if (! $usuario->ativo) {
            Auth::logout();
            Auditoria::registrar($usuario->id, 'login.bloqueado', null, ['motivo' => 'usuario_inativo'], $ip, $agente);

            throw ValidationException::withMessages(['email' => 'Usuário ou senha inválidos.']);
        }

        // Equipe da plataforma e usuário de prefeitura com autenticador: senha certa ainda não basta; falta o código.
        // (Perfil de prefeitura obrigado e ainda sem autenticador entra e cadastra: middleware ExigeSegundoFator.)
        if (OrgaoAtual::ehPlataforma($usuario) || SegundoFator::ativo($usuario)) {
            Auth::logout();
            if (! $usuario->totp_secret) {
                Auditoria::registrar($usuario->id, 'login.bloqueado', null, ['motivo' => 'sem_segundo_fator'], $ip, $agente);

                throw ValidationException::withMessages(['email' => 'Usuário ou senha inválidos.']);
            }
            $request->session()->regenerate();
            $request->session()->put(self::SESSAO_PENDENTE, ['id' => $usuario->id, 'expira' => now()->addMinutes(5)->timestamp]);

            return redirect()->route('entrar.codigo');
        }

        $request->session()->regenerate();
        Auditoria::registrar($usuario->id, 'login.ok', null, [], $ip, $agente);

        return redirect()->intended(route('inicio'));
    }

    public function mostrarCodigo(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has(self::SESSAO_PENDENTE)) {
            return redirect()->route('entrar');
        }

        return view('auth.codigo');
    }

    /**
     * Confere o código do autenticador (vale uma vez, por 5 minutos depois da senha, 5 tentativas). Usuário de
     * prefeitura também pode usar um código de recuperação (vale uma vez).
     */
    public function confirmarCodigo(Request $request): RedirectResponse
    {
        $dados = $request->validate(['codigo' => ['required', 'string', 'max:20']]);
        $pendente = $request->session()->get(self::SESSAO_PENDENTE);
        if (! is_array($pendente) || ($pendente['expira'] ?? 0) < time()) {
            $request->session()->forget(self::SESSAO_PENDENTE);

            return redirect()->route('entrar')->withErrors(['email' => 'O tempo para digitar o código acabou. Entre de novo.']);
        }
        $usuario = User::query()->find($pendente['id']);
        $chave = 'segundo-fator:'.$pendente['id'];
        if (RateLimiter::tooManyAttempts($chave, self::MAX_FALHAS)) {
            $request->session()->forget(self::SESSAO_PENDENTE);
            Auditoria::registrar($pendente['id'], 'login.bloqueado', null, ['motivo' => 'segundo_fator'], $request->ip(), $request->userAgent());

            return redirect()->route('entrar')->withErrors(['email' => 'Muitas tentativas com o código. Aguarde 15 minutos e entre de novo.']);
        }
        $digitado = trim($dados['codigo']);
        $recuperacao = (bool) preg_match('/[a-z]/i', $digitado);
        $valido = $usuario && $usuario->ativo && $usuario->totp_secret && ($recuperacao
            ? SegundoFator::usarCodigoDeRecuperacao($usuario, $digitado)
            // O mesmo código do aplicativo não serve duas vezes (alguém que o viu não entra depois).
            : SegundoFator::codigoValido($usuario, preg_replace('/\D/', '', $digitado) ?? ''));
        if (! $valido) {
            RateLimiter::hit($chave, self::JANELA_BLOQUEIO);
            Auditoria::registrar($pendente['id'], 'login.falha', null, ['etapa' => 'segundo_fator'], $request->ip(), $request->userAgent());

            throw ValidationException::withMessages(['codigo' => 'Código inválido ou já usado. Confira o aplicativo autenticador.']);
        }
        RateLimiter::clear($chave);
        $request->session()->forget(self::SESSAO_PENDENTE);
        Auth::login($usuario);
        $request->session()->regenerate();
        Auditoria::registrar($usuario->id, 'login.ok', null, ['segundo_fator' => true, 'recuperacao' => $recuperacao], $request->ip(), $request->userAgent());
        if ($recuperacao) {
            Auditoria::registrar($usuario->id, 'segundo_fator.recuperacao_usada', 'usuario:'.$usuario->id, ['restantes' => SegundoFator::codigosRestantes($usuario)], $request->ip(), $request->userAgent());
        }

        if (OrgaoAtual::ehPlataforma($usuario)) {
            $request->session()->put(EhPlataforma::SESSAO_SEGUNDO_FATOR, ['id' => $usuario->id, 'em' => time()]);

            return redirect()->route('plataforma');
        }
        SegundoFator::marcarConfirmado($request, $usuario);

        return redirect()->intended(route('inicio'));
    }

    public function sair(Request $request): RedirectResponse
    {
        $usuarioId = $request->user()?->id;

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        Auditoria::registrar($usuarioId, 'logout', null, [], $request->ip(), $request->userAgent());

        return redirect()->route('entrar');
    }
}
