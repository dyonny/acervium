<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Support\SegundoFator;
use App\Support\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * "Segurança da conta" do usuário da prefeitura: cadastrar o aplicativo autenticador (QR), ver e trocar os códigos
 * de recuperação e desligar o segundo fator (só para quem não é obrigado). Toda mudança vai para a auditoria.
 */
class ContaSegurancaController extends Controller
{
    public function mostrar(Request $request): View
    {
        $usuario = $request->user();

        return view('conta.seguranca', [
            'ativo' => SegundoFator::ativo($usuario),
            'obrigatorio' => SegundoFator::obrigatorio($usuario),
            'restantes' => SegundoFator::codigosRestantes($usuario),
        ]);
    }

    public function ativar(Request $request): View|RedirectResponse
    {
        $usuario = $request->user();
        if (SegundoFator::ativo($usuario)) {
            return redirect()->route('conta.seguranca');
        }
        // O segredo novo fica na sessão até a pessoa confirmar um código (o banco só recebe o que funcionou).
        $segredo = $request->session()->get(SegundoFator::SESSAO_CADASTRO);
        if (! is_string($segredo) || $segredo === '') {
            $segredo = Totp::novoSegredo();
            $request->session()->put(SegundoFator::SESSAO_CADASTRO, $segredo);
        }

        return view('conta.ativar', [
            'qr' => SegundoFator::qrDataUri(Totp::uri($segredo, $usuario->email)),
            'segredo' => SegundoFator::segredoLegivel($segredo),
            'obrigatorio' => SegundoFator::obrigatorio($usuario),
        ]);
    }

    public function confirmar(Request $request): RedirectResponse
    {
        $usuario = $request->user();
        $dados = $request->validate(['codigo' => ['required', 'string', 'max:10']]);
        $segredo = $request->session()->get(SegundoFator::SESSAO_CADASTRO);
        if (! is_string($segredo) || SegundoFator::ativo($usuario)) {
            return redirect()->route('conta.seguranca.ativar');
        }
        if (! Totp::confere($segredo, $dados['codigo'])) {
            return back()->withErrors(['codigo' => 'Código não confere. Confira se o relógio do celular está certo e digite o código que aparece agora.']);
        }

        SegundoFator::ativar($usuario, $segredo);
        $codigos = SegundoFator::gerarCodigosDeRecuperacao($usuario);
        $request->session()->forget(SegundoFator::SESSAO_CADASTRO);
        SegundoFator::marcarConfirmado($request, $usuario);
        Auditoria::registrar($usuario->id, 'segundo_fator.ativado', 'usuario:'.$usuario->id, [], $request->ip(), $request->userAgent());

        return redirect()->route('conta.seguranca.codigos')->with('codigos_recuperacao', $codigos);
    }

    /** Mostra os códigos de recuperação uma vez, logo depois de gerados. */
    public function codigos(Request $request): View|RedirectResponse
    {
        $codigos = $request->session()->get('codigos_recuperacao');
        if (! is_array($codigos) || $codigos === []) {
            return redirect()->route('conta.seguranca');
        }

        return view('conta.codigos', ['codigos' => $codigos]);
    }

    public function novosCodigos(Request $request): RedirectResponse
    {
        $usuario = $request->user();
        $dados = $request->validate(['codigo' => ['required', 'string', 'max:10']]);
        if (! SegundoFator::codigoValido($usuario, $dados['codigo'])) {
            return back()->withErrors(['codigo' => 'Código do autenticador inválido ou já usado.']);
        }
        $codigos = SegundoFator::gerarCodigosDeRecuperacao($usuario);
        Auditoria::registrar($usuario->id, 'segundo_fator.codigos_gerados', 'usuario:'.$usuario->id, [], $request->ip(), $request->userAgent());

        return redirect()->route('conta.seguranca.codigos')->with('codigos_recuperacao', $codigos);
    }

    public function desativar(Request $request): RedirectResponse
    {
        $usuario = $request->user();
        if (SegundoFator::obrigatorio($usuario)) {
            return back()->withErrors(['codigo' => 'O seu perfil exige o segundo fator: ele não pode ser desligado.']);
        }
        $dados = $request->validate(['codigo' => ['required', 'string', 'max:10']]);
        if (! SegundoFator::codigoValido($usuario, $dados['codigo'])) {
            return back()->withErrors(['codigo' => 'Código do autenticador inválido ou já usado.']);
        }
        SegundoFator::desligar($usuario);
        Auditoria::registrar($usuario->id, 'segundo_fator.desativado', 'usuario:'.$usuario->id, [], $request->ip(), $request->userAgent());

        return redirect()->route('conta.seguranca')->with('status', 'Segundo fator desligado.');
    }
}
