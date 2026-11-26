<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\RegraArquivistica;
use App\Http\Controllers\Controller;
use App\Servicos\Estacao\ReceberDaEstacao;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Recebimento das estações de escaneamento (seção 13, item 12). Não usa sessão de usuário: a estação se
 * autentica pela assinatura HMAC do envio (ver ReceberDaEstacao). Fora do CSRF e com limite de requisições.
 * O tamanho do corpo deve ser limitado também na borda (client_max_body_size no proxy, upload_max_filesize no
 * PHP): o PHP recebe o upload inteiro antes de o Laravel conferir a assinatura.
 */
class EstacaoController extends Controller
{
    public function receber(Request $request, ReceberDaEstacao $servico): JsonResponse
    {
        $maxKb = (int) config('acervium.estacao.max_kb', 512000);
        $dados = $request->validate([
            'estacao' => ['required', 'string', 'max:40'],
            'id_local' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9-]+$/'],
            // Sem "|": é o separador da linha assinada.
            'lote' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9-]*$/'],
            'arquivo' => ['required', 'string', 'max:180', 'not_regex:/[|\r\n\/\\\\]/'],
            'sha256' => ['required', 'string', 'regex:/^[0-9a-f]{64}$/'],
            'bytes' => ['required', 'integer', 'min:1'],
            'paginas' => ['nullable', 'integer', 'min:0'],
            'capturado_em' => ['required', 'string', 'max:40'],
            'momento' => ['required', 'string', 'max:40'],
            'assinatura' => ['required', 'string', 'regex:/^[0-9a-f]{64}$/'],
            'conteudo' => ['required', 'file', 'max:'.$maxKb],
        ]);
        $campos = collect($dados)->except('conteudo')->map(fn ($v) => $v === null ? '' : (string) $v)->all();
        try {
            $r = $servico->receber($campos, $request->file('conteudo'), $request->ip());
        } catch (RegraArquivistica $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'id_local' => $r['recebimento']->id_local, 'sha256' => $r['recebimento']->sha256, 'novo' => $r['novo'],
            'recebido_em' => $r['recebimento']->created_at?->toIso8601String(),
        ], $r['novo'] ? 201 : 200);
    }
}
