<?php

namespace App\Http\Controllers\Api;

use App\Busca\BuscaFolhas;
use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\Dossie;
use App\Models\Fundo;
use App\Models\Volume;
use App\Support\Acesso;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Dossiês (processos e documentos avulsos) e busca por folha. Permissão no servidor, antes de qualquer
 * consulta; sem acesso = mesmo 404 de um inexistente (seção 10, regra 9). Tudo vai para a auditoria.
 */
class DossieController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $usuario = $request->user();
        $dossies = Acesso::aplicarDossies(Dossie::query()->with(['fundo:id,sigla,nome_curto', 'classe:id,codigo,nome'])->withCount('volumes'), $usuario)
            ->orderBy('codigo')->limit(200)->get();
        Auditoria::registrar($usuario->id, 'dossies.listado', null, ['quantidade' => $dossies->count()], $request->ip(), $request->userAgent());

        return response()->json(['dossies' => $dossies->map(fn (Dossie $d) => $this->resumo($d))->all()]);
    }

    public function show(Request $request, string $codigo): JsonResponse
    {
        $usuario = $request->user();
        $dossie = Dossie::query()->with(['fundo:id,sigla,nome_curto', 'classe', 'volumes.pecas'])->where('codigo', $codigo)
            ->when($usuario->orgao_id !== null, fn ($q) => $q->where('orgao_id', $usuario->orgao_id))->first();

        if (! $dossie || Gate::forUser($usuario)->denies('view', $dossie)) {
            Auditoria::registrar($usuario->id, $dossie ? 'dossie.negado' : 'dossie.nao_encontrado', 'dossie:'.$codigo, [], $request->ip(), $request->userAgent());
            return self::naoEncontrado();
        }
        Auditoria::registrar($usuario->id, 'dossie.visualizado', 'dossie:'.$codigo, [], $request->ip(), $request->userAgent());

        return response()->json($this->resumo($dossie) + [
            'volumes' => $dossie->volumes->map(fn (Volume $v) => [
                'numero' => $v->numero_volume,
                'folhas' => [$v->folha_inicial, $v->folha_final],
                'folhas_declaradas' => $v->folhas_declaradas,
                'folhas_lidas' => $v->folhas_lidas,
                'contagem_confere' => $v->contagemConfere(),
                'status' => $v->status,
                'hash_sha256' => $v->hash_sha256,
                'metadados' => collect($v->metadadosVigentes())->mapWithKeys(fn ($valor, $coluna) => [Volume::METADADOS_DECRETO[$coluna] => $valor])->all(),
                'versao_metadados' => $v->versoesMetadados()->max('versao') ?? 0,
                'pecas' => $v->pecas->map(fn ($p) => ['titulo' => $p->titulo, 'folhas' => [$p->pagina_inicial, $p->pagina_final]])->all(),
            ])->all(),
        ]);
    }

    public function buscarFolhas(Request $request, BuscaFolhas $busca): JsonResponse
    {
        $dados = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:200'],
            'secretaria' => ['nullable', 'string', 'max:12'],
            'ano' => ['nullable', 'integer', 'between:1800,2100'],
        ]);
        $fundoId = ! empty($dados['secretaria']) ? Fundo::query()->where('sigla', $dados['secretaria'])
            ->when($request->user()->orgao_id !== null, fn ($q) => $q->where('orgao_id', $request->user()->orgao_id))->value('id') : null;
        if (! empty($dados['secretaria']) && $fundoId === null) {
            return response()->json(['message' => 'Secretaria desconhecida.', 'errors' => ['secretaria' => ['Secretaria desconhecida.']]], 422);
        }
        $resultado = $busca->buscar($request->user(), $dados['q'], ['secretaria' => $fundoId, 'ano' => $dados['ano'] ?? null]);
        // Números do termo (CPF, RG) são mascarados na trilha de auditoria.
        $termo = preg_replace('/\d/', '#', mb_substr($dados['q'], 0, 120));
        Auditoria::registrar($request->user()->id, 'busca.folhas', null, ['termo' => $termo, 'total' => $resultado['total']], $request->ip(), $request->userAgent());

        return response()->json($resultado);
    }

    /** Mesma resposta para inexistente e sem acesso: não revela a existência de sigilosos. */
    public static function naoEncontrado(): JsonResponse
    {
        return response()->json(['mensagem' => 'Dossiê não encontrado.'], 404);
    }

    /** @return array<string, mixed> */
    private function resumo(Dossie $d): array
    {
        return [
            'codigo' => $d->codigo,
            'natureza' => $d->natureza,
            'numero' => $d->numero,
            'ano' => $d->ano,
            'assunto' => $d->assunto,
            'interessado' => $d->interessado,
            'sigilo' => $d->sigilo,
            'secretaria' => $d->fundo?->nome_curto,
            'classe' => $d->classe ? $d->classe->rotulo() : null,
            'quantidade_volumes' => $d->volumes_count ?? $d->volumes?->count(),
        ];
    }
}
