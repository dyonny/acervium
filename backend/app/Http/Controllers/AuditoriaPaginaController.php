<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Support\Acesso;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Página da auditoria. Os dados vêm de /api/auditoria, pelo script auditoria.js. */
class AuditoriaPaginaController extends Controller
{
    public function index(Request $request): View
    {
        // Mesma regra da API (Acesso::podeAuditar): 403 para quem não lê a auditoria.
        abort_unless(Acesso::podeAuditar($request->user()), 403);

        return view('auditoria', [
            'acoes' => Auditoria::ACOES,
        ]);
    }
}
