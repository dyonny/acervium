<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\Documento;
use App\Support\Acesso;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DocumentoController extends Controller
{
    private const POR_PAGINA = 50;

    /** Lista só o que o usuário pode ver. O filtro de acesso entra na consulta, antes da paginação. */
    public function index(Request $request): JsonResponse
    {
        $dados = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'fundo' => ['nullable', 'string', 'max:12'],
            'nivel' => ['nullable', 'in:publico,restrito,sigiloso'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);

        $consulta = Acesso::aplicar(
            Documento::query()->with(['fundo:id,sigla,nome_curto', 'tipo:id,codigo,nome,cor']),
            $request->user()
        );

        if (! empty($dados['q'])) {
            // Escapa curingas do LIKE para que a busca seja literal.
            $termo = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $dados['q']);
            $consulta->where('titulo', 'like', "%{$termo}%");
        }

        if (! empty($dados['fundo'])) {
            $consulta->whereHas('fundo', fn ($f) => $f->where('sigla', $dados['fundo']));
        }

        if (! empty($dados['nivel'])) {
            $consulta->where('nivel_acesso', $dados['nivel']);
        }

        $pagina = $consulta->orderByDesc('ano')->orderByDesc('id')->paginate(self::POR_PAGINA);

        Auditoria::registrar($request->user()->id, 'documentos.listado', null, [
            'q' => $dados['q'] ?? null,
            'fundo' => $dados['fundo'] ?? null,
            'nivel' => $dados['nivel'] ?? null,
            'pagina' => $pagina->currentPage(),
            'total' => $pagina->total(),
        ], $request->ip(), $request->userAgent());

        return response()->json([
            'total' => $pagina->total(),
            'pagina' => $pagina->currentPage(),
            'ultima_pagina' => $pagina->lastPage(),
            'itens' => collect($pagina->items())->map(fn (Documento $d) => $this->resumo($d))->all(),
        ]);
    }

    /**
     * Detalhe por código público. Documento inexistente e documento sem permissão
     * recebem a mesma resposta 404, para não revelar a existência de sigilosos.
     */
    public function show(Request $request, string $codigo): JsonResponse
    {
        $codigo = strtoupper(trim($codigo));
        $documento = Documento::query()
            ->with(['fundo:id,sigla,nome_curto', 'tipo:id,codigo,nome,cor', 'serie:id,codigo_classe', 'caixa:id,codigo'])
            ->where('codigo', $codigo)
            ->first();

        $usuario = $request->user();

        if ($documento === null || ! Acesso::pode($usuario, $documento)) {
            Auditoria::registrar($usuario->id, $documento ? 'documento.negado' : 'documento.nao_encontrado', $codigo, [], $request->ip(), $request->userAgent());

            return response()->json(['mensagem' => 'Documento não encontrado.'], 404);
        }

        Auditoria::registrar($usuario->id, 'documento.visualizado', $documento->codigo, [], $request->ip(), $request->userAgent());

        return response()->json([
            'documento' => $this->resumo($documento) + [
                'classe' => $documento->serie?->codigo_classe,
                'caixa' => $documento->caixa?->codigo,
                'hash_sha256' => $documento->hash_sha256,
            ],
        ]);
    }

    /** @return array<string, mixed> */
    private function resumo(Documento $d): array
    {
        return [
            'codigo' => $d->codigo,
            'titulo' => $d->titulo,
            'ano' => $d->ano,
            'paginas' => $d->paginas,
            'nivel_acesso' => $d->nivel_acesso,
            'contem_dados_pessoais' => $d->contem_dados_pessoais,
            'situacao' => $d->situacao,
            'fundo' => ['sigla' => $d->fundo?->sigla, 'nome' => $d->fundo?->nome_curto],
            'tipo' => ['codigo' => $d->tipo?->codigo, 'nome' => $d->tipo?->nome, 'cor' => $d->tipo?->cor],
        ];
    }
}
