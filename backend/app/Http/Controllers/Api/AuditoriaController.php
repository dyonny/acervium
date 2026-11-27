<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Support\Acesso;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Leitura da trilha de auditoria. Restrita a gestora e auditor externo. */
class AuditoriaController extends Controller
{
    private const POR_PAGINA = 50;

    public function index(Request $request): JsonResponse
    {
        if ($negado = $this->negarSeSemPermissao($request)) {
            return $negado;
        }

        $dados = $request->validate([
            'acao' => ['nullable', 'string', 'in:'.implode(',', Auditoria::ACOES)],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);

        // Cada cliente lê só a sua trilha.
        $consulta = Auditoria::query()->with('usuario:id,name,perfil')->where('orgao_id', \App\Support\OrgaoAtual::exigir($request->user()));

        if (! empty($dados['acao'])) {
            $consulta->where('acao', $dados['acao']);
        }

        $pagina = $consulta->orderByDesc('id')->paginate(self::POR_PAGINA);

        return response()->json([
            'total' => $pagina->total(),
            'pagina' => $pagina->currentPage(),
            'ultima_pagina' => $pagina->lastPage(),
            'itens' => collect($pagina->items())->map(fn (Auditoria $a) => [
                'id' => $a->id,
                'usuario' => $a->usuario?->perfil === 'plataforma' ? config('acervium.papel_plataforma') : ($a->usuario?->name ?? 'sistema'),
                'acao' => $a->acao,
                'alvo' => $a->alvo,
                'ip' => $a->usuario?->perfil === 'plataforma' ? null : $a->ip,
                'registrado_em' => $a->registrado_em?->toIso8601String(),
            ])->all(),
        ]);
    }

    /** Recalcula a cadeia inteira e informa o primeiro registro fora do lugar, se houver. */
    public function integridade(Request $request): JsonResponse
    {
        if ($negado = $this->negarSeSemPermissao($request)) {
            return $negado;
        }

        $primeiroInvalido = Auditoria::verificarCadeia();
        // O id do registro fora do lugar só aparece se for do próprio cliente (ou de evento sem órgão).
        if ($primeiroInvalido !== null) {
            $dono = Auditoria::query()->whereKey($primeiroInvalido)->value('orgao_id');
            if ($dono !== null && $dono !== \App\Support\OrgaoAtual::exigir($request->user())) {
                $primeiroInvalido = 0;
            }
        }

        return response()->json([
            'integra' => $primeiroInvalido === null,
            'primeiro_invalido' => $primeiroInvalido,
        ]);
    }

    private function negarSeSemPermissao(Request $request): ?JsonResponse
    {
        if (Acesso::podeAuditar($request->user())) {
            return null;
        }

        return response()->json(['mensagem' => 'Acesso negado.'], 403);
    }
}
