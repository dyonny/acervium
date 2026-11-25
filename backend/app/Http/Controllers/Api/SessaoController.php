<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Acesso;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SessaoController extends Controller
{
    /** Quem é o usuário, o perfil e os níveis que ele enxerga. Nada de senha ou dado interno. */
    public function eu(Request $request): JsonResponse
    {
        $usuario = $request->user();

        return response()->json([
            'nome' => $usuario->name,
            'email' => $usuario->email,
            'perfil' => $usuario->perfil,
            'papel' => config("acervium.perfis.{$usuario->perfil}.papel"),
            'niveis' => Acesso::niveisDo($usuario),
            'fundo_id' => $usuario->fundo_id,
        ]);
    }
}
