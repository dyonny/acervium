<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Models\Fundo;
use App\Models\User;
use App\Support\Menu;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Cadastro e manutenção de usuários pelo administrador.
 * O novo usuário não recebe senha: recebe um link para criar a própria (primeiro acesso).
 * Na auditoria, o alvo é o id do usuário, para não gravar e-mail nem nome.
 */
class UsuarioGestaoController extends Controller
{
    public function criar(Request $request): View
    {
        $this->autorizar($request);

        return view('usuarios.formulario', [
            'usuario' => new User(['perfil' => 'consulta', 'ativo' => true]),
            'fundos' => Fundo::query()->where('orgao_id', $this->orgao($request))->orderBy('nome_curto')->get(['id', 'nome_curto']),
            'perfis' => array_keys(config('acervium.perfis')),
            'modo' => 'criar',
        ]);
    }

    public function salvar(Request $request): RedirectResponse
    {
        $this->autorizar($request);
        $dados = $this->validar($request, null);

        $usuario = User::create([
            'name' => $dados['name'],
            'email' => $dados['email'],
            'password' => Str::password(32),
            'orgao_id' => $this->orgao($request),
            'perfil' => $dados['perfil'],
            'fundo_id' => $dados['fundo_id'],
            'ativo' => $dados['ativo'],
        ]);

        Password::sendResetLink(['email' => $usuario->email]);

        Auditoria::registrar($request->user()->id, 'usuario.criado', 'usuario:'.$usuario->id, [
            'perfil' => $usuario->perfil,
            'fundo_id' => $usuario->fundo_id,
            'ativo' => $usuario->ativo,
            'link_de_primeiro_acesso' => true,
        ], $request->ip(), $request->userAgent());

        return redirect()->route('usuarios')->with('status', 'Usuário criado. Enviamos um link para ele criar a senha.');
    }

    public function editar(Request $request, User $usuario): View
    {
        $this->autorizar($request, $usuario);

        return view('usuarios.formulario', [
            'usuario' => $usuario,
            'fundos' => Fundo::query()->where('orgao_id', $this->orgao($request))->orderBy('nome_curto')->get(['id', 'nome_curto']),
            'perfis' => array_keys(config('acervium.perfis')),
            'modo' => 'editar',
        ]);
    }

    public function atualizar(Request $request, User $usuario): RedirectResponse
    {
        $this->autorizar($request, $usuario);
        $dados = $this->validar($request, $usuario);

        $admin = $request->user();
        $ehEleMesmo = $admin->id === $usuario->id;
        if ($ehEleMesmo && ($dados['ativo'] === false || $dados['perfil'] !== 'admin')) {
            return back()->withInput()->withErrors([
                'perfil' => 'Você não pode desativar a própria conta nem tirar o seu perfil de administrador.',
            ]);
        }

        $antes = $usuario->only(['name', 'perfil', 'fundo_id', 'ativo']);
        $usuario->update([
            'name' => $dados['name'],
            'perfil' => $dados['perfil'],
            'fundo_id' => $dados['fundo_id'],
            'ativo' => $dados['ativo'],
        ]);

        $alterados = array_keys(array_filter(
            $usuario->only(['name', 'perfil', 'fundo_id', 'ativo']),
            fn ($valor, $campo) => $valor !== $antes[$campo],
            ARRAY_FILTER_USE_BOTH
        ));

        $acao = ($antes['ativo'] && ! $usuario->ativo) ? 'usuario.desativado' : 'usuario.alterado';
        Auditoria::registrar($admin->id, $acao, 'usuario:'.$usuario->id, [
            'campos_alterados' => $alterados,
            'perfil_anterior' => $antes['perfil'],
            'perfil_atual' => $usuario->perfil,
        ], $request->ip(), $request->userAgent());

        return redirect()->route('usuarios')->with('status', 'Usuário atualizado.');
    }

    /** Reenvia o link para criar ou trocar a senha (primeiro acesso ou esqueci a senha pelo admin). */
    public function reenviarLink(Request $request, User $usuario): RedirectResponse
    {
        $this->autorizar($request, $usuario);

        Password::sendResetLink(['email' => $usuario->email]);
        Auditoria::registrar($request->user()->id, 'usuario.link_enviado', 'usuario:'.$usuario->id, [], $request->ip(), $request->userAgent());

        return redirect()->route('usuarios')->with('status', 'Link enviado para o e-mail do usuário.');
    }

    /**
     * Usuário perdeu o celular: o admin apaga o autenticador e os códigos de recuperação dele. Se o perfil exige
     * segundo fator, ele cadastra um novo na próxima entrada. O admin não redefine o próprio (usa Segurança da conta).
     */
    public function redefinirSegundoFator(Request $request, User $usuario): RedirectResponse
    {
        $this->autorizar($request, $usuario);
        if ($usuario->id === $request->user()->id) {
            return back()->withErrors(['segundo_fator' => 'Para o seu próprio autenticador, use Segurança da conta.']);
        }
        \App\Support\SegundoFator::desligar($usuario);
        Auditoria::registrar($request->user()->id, 'usuario.segundo_fator_redefinido', 'usuario:'.$usuario->id, [], $request->ip(), $request->userAgent());

        return redirect()->route('usuarios.editar', $usuario)->with('status', 'Autenticador redefinido. A pessoa cadastra um novo na próxima entrada.');
    }

    /** Admin do cliente; o usuário alvo, quando há, precisa ser do mesmo órgão (senão, 404). */
    private function autorizar(Request $request, ?User $alvo = null): void
    {
        abort_unless(Menu::permite($request->user(), 'usuarios'), 403);
        abort_if($alvo !== null && $alvo->orgao_id !== $this->orgao($request), 404);
    }

    private function orgao(Request $request): int
    {
        return \App\Support\OrgaoAtual::exigir($request->user());
    }

    /** @return array<string, mixed> */
    private function validar(Request $request, ?User $usuario): array
    {
        $dados = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => [$usuario ? 'nullable' : 'required', 'string', 'email', 'max:190', 'unique:users,email'.($usuario ? ','.$usuario->id : '')],
            'perfil' => ['required', 'in:'.implode(',', array_keys(config('acervium.perfis')))],
            'fundo_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('fundos', 'id')->where('orgao_id', $this->orgao($request))],
            'ativo' => ['sometimes', 'boolean'],
        ]);

        $dados['ativo'] = $request->boolean('ativo');
        $dados['fundo_id'] = $dados['fundo_id'] ?? null;

        return $dados;
    }
}
