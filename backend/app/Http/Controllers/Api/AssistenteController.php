<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\RegraArquivistica;
use App\Http\Controllers\Api\Concerns\LocalizaDossie;
use App\Http\Controllers\Controller;
use App\Models\AcaoProposta;
use App\Servicos\Assistente\Assistente;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Assistente de IA (seção 13, item 14): pede propostas e decide. Desligado por padrão; nada roda sem aprovação.
 */
class AssistenteController extends Controller
{
    use LocalizaDossie;

    private const PERFIS = ['gestora', 'admin'];

    public function __construct(private Assistente $assistente)
    {
    }

    public function propor(Request $request): JsonResponse
    {
        $this->exigirPerfil($request, self::PERFIS);
        $dados = $request->validate(['pedido' => ['required', 'string', 'max:1000']]);
        try {
            $propostas = $this->assistente->propor($request->user(), $dados['pedido']);
        } catch (RegraArquivistica $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['propostas' => array_map(fn (AcaoProposta $p) => $this->proposta($p), $propostas)], 201);
    }

    public function index(Request $request): JsonResponse
    {
        $this->exigirPerfil($request, self::PERFIS);

        $visiveis = \App\Support\Acesso::aplicarDossies(\App\Models\Dossie::query(), $request->user())->where('orgao_id', $this->orgaoDo($request))->select('codigo');

        return response()->json(['propostas' => AcaoProposta::query()->where('orgao_id', $this->orgaoDo($request))->whereIn('alvo', $visiveis)->latest('id')->limit(100)->get()
            ->map(fn (AcaoProposta $p) => $this->proposta($p))->all()]);
    }

    public function decidir(Request $request, int $id): JsonResponse
    {
        $this->exigirPerfil($request, self::PERFIS);
        $dados = $request->validate(['aprovar' => ['required', 'boolean'], 'motivo' => ['nullable', 'string', 'max:255']]);
        $proposta = AcaoProposta::query()->where('orgao_id', $this->orgaoDo($request))->findOrFail($id);
        try {
            $proposta = $this->assistente->decidir($proposta, $request->user(), (bool) $dados['aprovar'], $dados['motivo'] ?? null);
        } catch (RegraArquivistica $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($this->proposta($proposta));
    }

    private function proposta(AcaoProposta $p): array
    {
        return ['id' => $p->id, 'acao' => $p->acao, 'rotulo' => Assistente::ACOES[$p->acao] ?? $p->acao, 'alvo' => $p->alvo,
            'justificativa' => $p->justificativa, 'origem' => $p->origem, 'situacao' => $p->situacao, 'resultado' => $p->resultado];
    }
}
