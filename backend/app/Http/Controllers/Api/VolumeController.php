<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\RegraArquivistica;
use App\Http\Controllers\Controller;
use App\Models\Dossie;
use App\Models\Volume;
use App\Servicos\Certificacao\ServicoCertificacao;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Ações arquivísticas sobre volumes (seções 7 e 10): justificar a contagem, certificar, corrigir metadado
 * como nova versão e juntar. Só gestora e admin; quem não pode ver o dossiê recebe 404, quem vê mas não
 * pode gerir recebe 403. Regra violada vira 422 com a mensagem para o usuário.
 */
class VolumeController extends Controller
{
    public function __construct(private ServicoCertificacao $servico)
    {
    }

    public function justificar(Request $request, string $codigo, int $numero): JsonResponse
    {
        $dados = $request->validate(['motivo' => ['required', 'string', 'max:1000']]);

        return $this->executar($request, $codigo, $numero, fn (Volume $v) => $this->servico->justificar($v, $request->user(), $dados['motivo'], $request->ip()));
    }

    public function certificar(Request $request, string $codigo, int $numero): JsonResponse
    {
        return $this->executar($request, $codigo, $numero, fn (Volume $v) => $this->servico->certificar($v, $request->user(), $request->ip()));
    }

    public function corrigirMetadado(Request $request, string $codigo, int $numero): JsonResponse
    {
        $dados = $request->validate([
            'campos' => ['required', 'array', 'min:1'],
            'campos.*' => ['string', 'max:255'],
            'motivo' => ['required', 'string', 'max:255'],
        ]);

        return $this->executar($request, $codigo, $numero, fn (Volume $v) => $this->servico->corrigirMetadado($v, $request->user(), $dados['campos'], $dados['motivo'], $request->ip()), 201);
    }

    public function juntar(Request $request, string $codigo): JsonResponse
    {
        $dados = $request->validate(['motivo' => ['required', 'string', 'max:255'], 'folhas' => ['required', 'integer', 'between:1,2000']]);
        $dossie = $this->dossieGerivel($request, $codigo);
        try {
            $volume = $this->servico->juntar($dossie, $request->user(), $dados['motivo'], (int) $dados['folhas'], $request->ip());
        } catch (RegraArquivistica $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['volume' => $volume->numero_volume, 'folhas' => [$volume->folha_inicial, $volume->folha_final], 'status' => $volume->status], 201);
    }

    private function executar(Request $request, string $codigo, int $numero, callable $acao, int $status = 200): JsonResponse
    {
        $dossie = $this->dossieGerivel($request, $codigo);
        $volume = $dossie->volumes()->where('numero_volume', $numero)->first();
        if ($volume === null) {
            abort(DossieController::naoEncontrado());
        }
        try {
            $resultado = $acao($volume);
        } catch (RegraArquivistica $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        $volume->refresh();

        return response()->json([
            'volume' => $volume->numero_volume,
            'status' => $volume->status,
            'hash_sha256' => $volume->hash_sha256,
            'versao_metadados' => $resultado instanceof \App\Models\MetadadoVersao ? $resultado->versao : null,
        ], $status);
    }

    private function dossieGerivel(Request $request, string $codigo): Dossie
    {
        $orgaoId = $request->user()->orgao_id;
        $dossie = Dossie::query()->where('codigo', $codigo)->when($orgaoId !== null, fn ($q) => $q->where('orgao_id', $orgaoId))->first();
        $gate = Gate::forUser($request->user());
        if (! $dossie || $gate->denies('view', $dossie)) {
            abort(DossieController::naoEncontrado());
        }
        abort_if($gate->denies('gerir', $dossie), 403);

        return $dossie;
    }
}
