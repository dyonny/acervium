<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\RegraArquivistica;
use App\Http\Controllers\Api\Concerns\LocalizaDossie;
use App\Models\RecebimentoEstacao;
use App\Servicos\Estacao\VincularRecebimento;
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
    use LocalizaDossie;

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

    /** Arquivos recebidos das estações do órgão que ainda não foram ligados a um volume (gestora e admin). */
    public function pendentes(Request $request): JsonResponse
    {
        $this->exigirPerfil($request, ['gestora', 'admin']);
        $lista = RecebimentoEstacao::query()->with('estacao:id,codigo,nome,orgao_id')->whereNull('volume_id')
            ->whereHas('estacao', fn ($q) => $q->where('orgao_id', $this->orgaoDo($request)))
            ->orderBy('capturado_em')->limit(200)->get();

        return response()->json(['recebimentos' => $lista->map(fn (RecebimentoEstacao $r) => [
            'id' => $r->id, 'estacao' => $r->estacao->nome, 'lote' => $r->lote_codigo, 'arquivo' => $r->arquivo,
            'paginas' => $r->paginas, 'bytes' => $r->bytes, 'capturado_em' => $r->capturado_em?->toDateTimeString(),
        ])->all()]);
    }

    /** Liga o arquivo ao volume que ele digitaliza e pede o OCR. Gestora e admin, sobre dossiê que podem gerir. */
    public function vincular(Request $request, int $id, VincularRecebimento $servico): JsonResponse
    {
        $this->exigirPerfil($request, ['gestora', 'admin']);
        $dados = $request->validate(['dossie' => ['required', 'string', 'max:30'], 'volume' => ['required', 'integer', 'between:1,9999']]);
        $recebimento = RecebimentoEstacao::query()->with('estacao')->findOrFail($id);
        abort_unless($recebimento->estacao->orgao_id === $this->orgaoDo($request), 404);
        $volume = $this->volumeDo($this->dossieGerivel($request, $dados['dossie']), (int) $dados['volume']);
        try {
            $r = $servico->vincular($recebimento, $volume, $request->user());
        } catch (RegraArquivistica $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['dossie' => $dados['dossie'], 'volume' => $r['volume']->numero_volume, 'ocr_pedido' => $r['ocr_pedido'], 'aviso' => $r['aviso']]);
    }
}
