<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\RegraArquivistica;
use App\Http\Controllers\Api\Concerns\LocalizaDossie;
use App\Http\Controllers\Controller;
use App\Models\Alerta;
use App\Models\Amostragem;
use App\Models\Auditoria;
use App\Models\Lote;
use App\Models\PacoteExportacao;
use App\Servicos\Captura\ConferenciaAmostral;
use App\Servicos\Captura\ControleImagem;
use App\Servicos\Exportacao\PacoteBagit;
use App\Servicos\Gestao\Alertas;
use App\Servicos\Gestao\BoletimMedicao;
use App\Servicos\Gestao\Duplicatas;
use App\Servicos\Gestao\Produtividade;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gestão do contrato e da captura (seções 12 e 13): controle de imagem, amostragem, produtividade, boletim
 * de medição, duplicatas, alertas, exportação BagIt e devolução do acervo. Só gestora e admin do ÓRGÃO INTEIRO
 * (sem secretaria definida), porque estas visões cruzam todas as secretarias; alertas: também ouvidoria e comissão,
 * cada uma vendo os seus. O controle de imagem segue a permissão do dossiê. Regra violada vira 422.
 */
class GestaoController extends Controller
{
    use LocalizaDossie;

    private const GESTAO = ['gestora', 'admin'];

    public function controleImagem(Request $request, string $codigo, int $numero, ControleImagem $controle): JsonResponse
    {
        $dados = $request->validate([
            'medidas' => ['required', 'array', 'min:1', 'max:5000'],
            'medidas.*.dpi' => ['nullable', 'integer', 'between:1,4800'],
            'medidas.*.inclinacao' => ['nullable', 'numeric', 'between:-90,90'],
            'medidas.*.tinta' => ['nullable', 'numeric', 'between:0,1'],
            'medidas.*.largura_px' => ['nullable', 'integer', 'min:1'],
            'medidas.*.altura_px' => ['nullable', 'integer', 'min:1'],
            'medidas.*.dhash' => ['nullable', 'string', 'regex:/^[0-9a-f]{16}$/'],
        ]);
        $volume = $this->volumeDo($this->dossieGerivel($request, $codigo), $numero);

        return $this->regra(fn () => $controle->avaliarVolume($volume, $dados['medidas'], $request->user()));
    }

    public function sortearAmostra(Request $request, string $codigo, ConferenciaAmostral $amostral): JsonResponse
    {
        $this->exigirGestaoDoOrgao($request);
        $dados = $request->validate(['confianca' => ['nullable', 'numeric', 'between:0.8,0.999'], 'taxa_tolerada' => ['nullable', 'numeric', 'between:0.005,0.2']]);
        $lote = $this->lote($request, $codigo);

        return $this->regra(function () use ($amostral, $lote, $request, $dados) {
            $a = $amostral->sortearAmostra($lote, $request->user(), (float) ($dados['confianca'] ?? 0.95), (float) ($dados['taxa_tolerada'] ?? 0.02));

            return ['amostragem' => $a->id, 'populacao' => $a->populacao, 'tamanho_amostra' => $a->tamanho_amostra, 'paginas' => $a->sorteados, 'semente' => $a->semente];
        }, 201);
    }

    public function decidirAmostra(Request $request, int $id, ConferenciaAmostral $amostral): JsonResponse
    {
        $this->exigirGestaoDoOrgao($request);
        $dados = $request->validate(['erros' => ['required', 'integer', 'min:0']]);
        $amostra = Amostragem::query()->with('lote.fundo')->findOrFail($id);
        abort_unless($amostra->lote->fundo->orgao_id === $this->orgaoDo($request), 404);

        return $this->regra(fn () => ['resultado' => $amostral->decidir($amostra, $request->user(), (int) $dados['erros'])->resultado]);
    }

    public function produtividade(Request $request, Produtividade $produtividade): JsonResponse
    {
        $this->exigirGestaoDoOrgao($request);
        $dados = $request->validate(['de' => ['nullable', 'date'], 'ate' => ['nullable', 'date']]);
        $de = isset($dados['de']) ? Carbon::parse($dados['de']) : Carbon::today()->subDays(30);
        $ate = isset($dados['ate']) ? Carbon::parse($dados['ate']) : Carbon::today();
        if ($ate->lt($de)) {
            return response()->json(['message' => 'A data final não pode ser anterior à inicial.'], 422);
        }
        Auditoria::registrar($request->user()->id, 'produtividade.consultada', null, ['de' => $de->toDateString(), 'ate' => $ate->toDateString()], $request->ip());

        return response()->json($produtividade->painel($this->orgaoDo($request), $de, $ate));
    }

    public function medicao(Request $request, BoletimMedicao $boletim): JsonResponse|Response
    {
        $this->exigirGestaoDoOrgao($request);
        $dados = $request->validate(['competencia' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'], 'formato' => ['nullable', 'in:json,csv']]);
        [$ano, $mes] = array_map('intval', explode('-', $dados['competencia']));
        $resultado = $boletim->gerar($this->orgaoDo($request), $ano, $mes);
        Auditoria::registrar($request->user()->id, 'medicao.boletim', 'competencia:'.$dados['competencia'], $resultado['total'] + ['formato' => $dados['formato'] ?? 'json'], $request->ip());

        if (($dados['formato'] ?? 'json') === 'csv') {
            return response($boletim->csv($resultado), 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="boletim-medicao-'.$dados['competencia'].'.csv"',
            ]);
        }

        return response()->json($resultado);
    }

    public function duplicatas(Request $request, Duplicatas $duplicatas): JsonResponse
    {
        $this->exigirGestaoDoOrgao($request);
        $pares = $duplicatas->encontrar($request->user());
        Auditoria::registrar($request->user()->id, 'duplicatas.consultadas', null, ['pares' => count($pares)], $request->ip());

        return response()->json(['pares' => $pares]);
    }

    public function alertas(Request $request): JsonResponse
    {
        $this->exigirGestaoDoOrgao($request, ['gestora', 'admin', 'ouvidoria', 'comissao']);
        $tipos = match ($request->user()->perfil) {
            'ouvidoria' => ['lai_a_vencer', 'lai_vencido'],
            'comissao' => ['guarda_vencida', 'guarda_a_vencer'],
            default => array_keys(Alerta::TIPOS),
        };
        $alertas = Alerta::query()->where('orgao_id', $this->orgaoDo($request))->whereNull('resolvido_em')->whereIn('tipo', $tipos)
            ->orderBy('vence_em')->limit(500)->get(['tipo', 'referencia', 'mensagem', 'vence_em']);

        return response()->json(['alertas' => $alertas->map(fn (Alerta $a) => [
            'tipo' => $a->tipo, 'rotulo' => Alerta::TIPOS[$a->tipo] ?? $a->tipo, 'referencia' => $a->referencia, 'mensagem' => $a->mensagem, 'vence_em' => $a->vence_em?->toDateString(),
        ])->all()]);
    }

    public function gerarAlertas(Request $request, Alertas $alertas): JsonResponse
    {
        $this->exigirGestaoDoOrgao($request);

        return response()->json(['por_tipo' => $alertas->gerar($this->orgaoDo($request))]);
    }

    public function exportar(Request $request, PacoteBagit $bagit): JsonResponse
    {
        $this->exigirGestaoDoOrgao($request);
        $dados = $request->validate(['finalidade' => ['nullable', 'in:exportacao,devolucao']]);

        return $this->regra(fn () => $this->pacote($bagit->gerar($this->orgaoDo($request), $request->user(), $dados['finalidade'] ?? 'exportacao', $request->ip())), 201);
    }

    public function exportacoes(Request $request): JsonResponse
    {
        $this->exigirGestaoDoOrgao($request);

        return response()->json(['pacotes' => PacoteExportacao::query()->where('orgao_id', $this->orgaoDo($request))->latest('id')->limit(50)->get()
            ->map(fn (PacoteExportacao $p) => $this->pacote($p))->all()]);
    }

    public function relatorioDevolucao(Request $request, int $id, PacoteBagit $bagit): JsonResponse
    {
        $this->exigirGestaoDoOrgao($request);
        $pacote = PacoteExportacao::query()->where('orgao_id', $this->orgaoDo($request))->findOrFail($id);

        return $this->regra(fn () => $bagit->relatorioDevolucao($pacote, $request->user()));
    }

    private function pacote(PacoteExportacao $p): array
    {
        return ['id' => $p->id, 'finalidade' => $p->finalidade, 'caminho' => $p->caminho, 'hash_manifesto' => $p->hash_manifesto,
            'dossies' => $p->dossies, 'volumes' => $p->volumes, 'bytes' => $p->bytes, 'gerado_em' => $p->created_at?->toDateTimeString()];
    }

    private function lote(Request $request, string $codigo): Lote
    {
        $lote = Lote::query()->with('fundo')->where('codigo', $codigo)->first();
        abort_unless($lote && $lote->fundo->orgao_id === $this->orgaoDo($request), 404);

        return $lote;
    }

    private function regra(callable $acao, int $status = 200): JsonResponse
    {
        try {
            return response()->json($acao(), $status);
        } catch (RegraArquivistica $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
