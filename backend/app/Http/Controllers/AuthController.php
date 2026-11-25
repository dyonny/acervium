<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthController extends Controller
{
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

        if (! Auth::attempt(['email' => $dados['email'], 'password' => $dados['password']])) {
            Auditoria::registrar(null, 'login.falha', null, ['email_informado' => mb_substr($dados['email'], 0, 190)], $ip, $agente);

            // Mensagem genérica: não revela se o e-mail existe.
            throw ValidationException::withMessages(['email' => 'Usuário ou senha inválidos.']);
        }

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
