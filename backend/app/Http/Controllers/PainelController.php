<?php

namespace App\Http\Controllers;

use App\Models\Orgao;
use App\Servicos\Painel\PainelArquivo;
use App\Support\OrgaoAtual;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Painel do arquivo (protótipo, tela "painel"): números reais do acervo que o perfil pode abrir. */
class PainelController extends Controller
{
    public function mostrar(Request $request, PainelArquivo $painel): View
    {
        $usuario = $request->user();
        $orgaoId = OrgaoAtual::exigir($usuario);

        return view('painel', [
            'dados' => $painel->resumo($usuario, $orgaoId),
            'orgao' => Orgao::query()->find($orgaoId),
        ]);
    }
}
