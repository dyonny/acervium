<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Telas das seções 12 e 13. Os dados vêm da API pelos scripts gestao.js e lai.js; aqui só se confere o
 * acesso, com a mesma regra da API (esconder no menu não basta).
 */
class GestaoPaginaController extends Controller
{
    /** Gestão do contrato: gestora e admin do órgão inteiro (sem secretaria). */
    public function gestao(Request $request): View
    {
        $u = $request->user();
        abort_unless($u->ativo && in_array($u->perfil, ['gestora', 'admin'], true) && $u->fundo_id === null, 403);

        return view('gestao', ['competencia' => now()->format('Y-m'), 'de' => now()->subDays(30)->toDateString(), 'ate' => now()->toDateString()]);
    }

    /** Pedidos LAI: ouvidoria, gestora e admin. */
    public function lai(Request $request): View
    {
        $u = $request->user();
        abort_unless($u->ativo && in_array($u->perfil, ['ouvidoria', 'gestora', 'admin'], true), 403);

        return view('lai', ['hoje' => now()->toDateString()]);
    }
}
