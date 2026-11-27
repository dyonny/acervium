<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthController extends Controller
{
    /** Falhas seguidas que bloqueiam o e-mail. */
    public const MAX_FALHAS = 5;

    /** Segundos de bloqueio após a última falha (15 minutos). */
    public const JANELA_BLOQUEIO = 900;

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
            Auditoria::registrar(null, 'login.bloqueado_por_falhas', null, [], $ip, $agente, \App\Models\User::query()->where('email', $dados['email'])->value('orgao_id'));

            throw ValidationException::withMessages([
                'email' => "Conta temporariamente bloqueada por excesso de tentativas. Tente de novo em {$minutos} min.",
            ]);
        }

        if (! Auth::attempt(['email' => $dados['email'], 'password' => $dados['password']])) {
            RateLimiter::hit($chave, self::JANELA_BLOQUEIO);
            // E-mail de usuário conhecido: a falha vai para a trilha do órgão dele (o admin vê tentativas contra as contas).
            Auditoria::registrar(null, 'login.falha', null, ['email_informado' => mb_substr($dados['email'], 0, 190)], $ip, $agente, \App\Models\User::query()->where('email', $dados['email'])->value('orgao_id'));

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

        $request->session()->regenerate();
        Auditoria::registrar($usuario->id, 'login.ok', null, [], $ip, $agente);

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
