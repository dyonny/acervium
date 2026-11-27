<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Menu;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Lista de usuários cadastrados. Só leitura, restrita ao perfil admin. */
class UsuariosPaginaController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless(Menu::permite($request->user(), 'usuarios'), 403);

        // Colunas explícitas: a senha (hash) nunca sai do banco nesta tela.
        $usuarios = User::query()
            ->with('fundo:id,nome_curto')
            ->where('orgao_id', \App\Support\OrgaoAtual::exigir($request->user()))
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'perfil', 'fundo_id', 'ativo']);

        return view('usuarios', [
            'usuarios' => $usuarios,
        ]);
    }
}
