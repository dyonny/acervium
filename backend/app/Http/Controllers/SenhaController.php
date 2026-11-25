<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Support\RegraSenha;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Recuperação de senha e primeiro acesso. O mesmo fluxo serve para os dois casos:
 * o usuário recebe um link e cria a própria senha.
 */
class SenhaController extends Controller
{
    /** Mensagem igual para e-mail cadastrado e não cadastrado (não revela quem existe). */
    private const MENSAGEM_ENVIO = 'Se o e-mail estiver cadastrado, você vai receber um link para criar uma nova senha.';

    public function esqueci(): View
    {
        return view('auth.esqueci-senha');
    }

    public function enviarLink(Request $request): RedirectResponse
    {
        $dados = $request->validate(['email' => ['required', 'string', 'email', 'max:190']]);

        Password::sendResetLink(['email' => $dados['email']]);
        Auditoria::registrar(null, 'senha.solicitada', null, [
            'email_informado' => mb_substr($dados['email'], 0, 190),
        ], $request->ip(), $request->userAgent());

        return back()->with('status', self::MENSAGEM_ENVIO);
    }

    public function redefinirForm(Request $request, string $token): View
    {
        return view('auth.redefinir-senha', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function redefinir(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email', 'max:190'],
            'password' => ['required', 'confirmed', RegraSenha::padrao()],
        ]);

        $status = Password::reset(
            $dados + ['password_confirmation' => $request->input('password_confirmation')],
            function ($usuario, string $senha) use ($request) {
                $usuario->forceFill(['password' => $senha, 'remember_token' => Str::random(60)])->save();
                Event::dispatch(new PasswordReset($usuario));
                Auditoria::registrar($usuario->id, 'senha.redefinida', null, [], $request->ip(), $request->userAgent());
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'Este link expirou ou já foi usado. Peça um novo link.']);
        }

        return redirect()->route('entrar')->with('status', 'Senha criada. Entre com a nova senha.');
    }
}
