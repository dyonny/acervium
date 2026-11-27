<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\RegraArquivistica;
use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\ConfiguracaoOrgao;
use App\Models\Lote;
use App\Models\Orgao;
use App\Servicos\NavegacaoAcervo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Configuração do órgão (especificação, seção 3). Ler: qualquer usuário ativo (a tela precisa saber o modelo).
 * Alterar: só gestora e admin, com registro na auditoria do antes e do depois. Trocar o modelo não move arquivo.
 */
class ConfiguracaoController extends Controller
{
    private const PERFIS_QUE_ALTERAM = ['gestora', 'admin'];

    public function mostrar(Request $request): JsonResponse
    {
        return response()->json($this->dados(ConfiguracaoOrgao::paraOrgao($this->orgaoId($request))));
    }

    public function atualizar(Request $request): JsonResponse
    {
        $usuario = $request->user();
        abort_unless($usuario->ativo && in_array($usuario->perfil, self::PERFIS_QUE_ALTERAM, true), 403);

        $dados = $request->validate([
            'organization_model' => ['sometimes', Rule::in(ConfiguracaoOrgao::MODELOS)],
            'ordem_pastas' => ['sometimes', 'array', 'size:3'],
            'ordem_pastas.*' => ['string', Rule::in(ConfiguracaoOrgao::NIVEIS), 'distinct'],
            'modo_separacao_padrao' => ['sometimes', Rule::in(Lote::MODOS)],
            'limite_confianca' => ['sometimes', 'numeric', 'between:0.5,0.99'],
            'ocr_paralelo' => ['sometimes', 'integer', 'between:1,64'],
            'modulos_ia' => ['sometimes', 'array'],
            'modulos_ia.*' => ['boolean'],
            'nunca_sai' => ['sometimes', 'array'],
            'nunca_sai.*' => ['string', Rule::in(['restrito', 'dado_pessoal'])],
        ]);
        if (isset($dados['modulos_ia']) && array_diff(array_keys($dados['modulos_ia']), ConfiguracaoOrgao::MODULOS) !== []) {
            return response()->json(['message' => 'Módulo de IA desconhecido.', 'errors' => ['modulos_ia' => ['Módulo de IA desconhecido.']]], 422);
        }

        // Ligar módulo de IA exige que o plano do cliente o inclua.
        $doPlano = ['paddle_ocr_vl' => 'ocr_ia', 'leitura_imagem' => 'ocr_ia', 'classificacao_api' => 'classificacao_ia', 'assistente' => 'assistente'];
        foreach (array_keys(array_filter($dados['modulos_ia'] ?? [])) as $m) {
            if (! \App\Support\Modulos::ativo($this->orgaoId($request), $doPlano[$m] ?? $m)) {
                $msg = 'O plano contratado não inclui: '.(\App\Support\Modulos::CATALOGO[$doPlano[$m] ?? $m] ?? $m).'.';

                return response()->json(['message' => $msg, 'errors' => ['modulos_ia' => [$msg]]], 422);
            }
        }

        $config = ConfiguracaoOrgao::paraOrgao($this->orgaoId($request));
        $antes = $this->dados($config);
        try {
            $config->fill($dados)->save();
        } catch (RegraArquivistica $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['configuracao' => [$e->getMessage()]]], 422);
        }
        $depois = $this->dados($config->refresh());

        $mudou = array_values(array_filter(array_keys($depois), fn ($k) => $antes[$k] !== $depois[$k]));
        if ($mudou !== []) {
            Auditoria::registrar($usuario->id, 'configuracao.alterada', 'orgao:'.$config->orgao_id, [
                'antes' => array_intersect_key($antes, array_flip($mudou)),
                'depois' => array_intersect_key($depois, array_flip($mudou)),
            ], $request->ip(), $request->userAgent());
        }

        return response()->json($depois);
    }

    public function navegacao(Request $request, NavegacaoAcervo $navegacao): JsonResponse
    {
        return response()->json($navegacao->montar($request->user(), ConfiguracaoOrgao::paraOrgao($this->orgaoId($request))));
    }

    private function orgaoId(Request $request): int
    {
        return \App\Support\OrgaoAtual::exigir($request->user());
    }

    /** @return array<string, mixed> */
    private function dados(ConfiguracaoOrgao $c): array
    {
        return [
            'organization_model' => $c->organization_model,
            'ordem_pastas' => $c->ordem_pastas ?? ConfiguracaoOrgao::NIVEIS,
            'niveis_da_arvore' => $c->niveisDaArvore(),
            'modo_separacao_padrao' => $c->modo_separacao_padrao,
            'limite_confianca' => (float) $c->limite_confianca,
            'ocr_paralelo' => (int) $c->ocr_paralelo,
            'modulos_ia' => array_merge(array_fill_keys(ConfiguracaoOrgao::MODULOS, false), $c->modulos_ia ?? []),
            'nunca_sai' => $c->nuncaSai(),
        ];
    }
}
