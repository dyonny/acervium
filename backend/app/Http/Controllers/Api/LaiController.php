<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\RegraArquivistica;
use App\Http\Controllers\Api\Concerns\LocalizaDossie;
use App\Http\Controllers\Controller;
use App\Models\PedidoLai;
use App\Models\VersaoTarjada;
use App\Servicos\Lai\PedidosLai;
use App\Servicos\Lai\Tarja;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * LAI (seção 9.8; seção 13, item 10): pedidos com prazo de 20 + 10 dias, versão tarjada de volume
 * certificado e publicação no portal depois da revisão. Ouvidoria, gestora e admin; publicar só gestora e admin.
 */
class LaiController extends Controller
{
    use LocalizaDossie;

    private const LAI = ['ouvidoria', 'gestora', 'admin'];

    public function __construct(private PedidosLai $pedidos, private Tarja $tarja)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $this->exigirPerfil($request, self::LAI);
        $lista = PedidoLai::query()->where('orgao_id', $this->orgaoDo($request))->orderByRaw("case situacao when 'aberto' then 0 else 1 end")
            ->orderBy('prazo_em')->limit(200)->get();

        return response()->json(['pedidos' => $lista->map(fn (PedidoLai $p) => $this->pedido($p))->all()]);
    }

    public function registrar(Request $request): JsonResponse
    {
        $this->exigirPerfil($request, self::LAI);
        $dados = $request->validate([
            'solicitante' => ['required', 'string', 'max:180'], 'descricao' => ['required', 'string', 'max:5000'],
            'recebido_em' => ['nullable', 'date'], 'protocolo' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9\/.-]+$/'],
        ]);

        return $this->regra(fn () => $this->pedido($this->pedidos->registrar($this->orgaoDo($request), $request->user(), $dados['solicitante'], $dados['descricao'], $dados['recebido_em'] ?? null, $dados['protocolo'] ?? null)), 201);
    }

    public function prorrogar(Request $request, string $protocolo): JsonResponse
    {
        $this->exigirPerfil($request, self::LAI);
        $dados = $request->validate(['motivo' => ['required', 'string', 'max:255']]);

        return $this->regra(fn () => $this->pedido($this->pedidos->prorrogar($this->pedidoDe($request, $protocolo), $request->user(), $dados['motivo'])));
    }

    public function responder(Request $request, string $protocolo): JsonResponse
    {
        $this->exigirPerfil($request, self::LAI);
        $dados = $request->validate([
            'situacao' => ['required', 'in:respondido,negado,parcial'], 'resposta' => ['required', 'string', 'max:10000'],
            'dossie' => ['nullable', 'string', 'max:30'],
        ]);
        $dossie = isset($dados['dossie']) ? $this->dossieVisivel($request, $dados['dossie']) : null;

        return $this->regra(fn () => $this->pedido($this->pedidos->responder($this->pedidoDe($request, $protocolo), $request->user(), $dados['situacao'], $dados['resposta'], $dossie)));
    }

    public function gerarTarja(Request $request, string $codigo, int $numero): JsonResponse
    {
        $this->exigirPerfil($request, self::LAI);
        $dados = $request->validate(['pedido' => ['nullable', 'string', 'max:30']]);
        $volume = $this->volumeDo($this->dossieVisivel($request, $codigo), $numero);
        $pedido = isset($dados['pedido']) ? $this->pedidoDe($request, $dados['pedido']) : null;

        return $this->regra(function () use ($volume, $request, $pedido) {
            $v = $this->tarja->gerarVersao($volume, $request->user(), $pedido);

            return ['versao' => $v->id, 'ocorrencias' => $v->ocorrencias, 'hash_texto' => $v->hash_texto, 'texto' => $v->texto_tarjado, 'publicada' => false];
        }, 201);
    }

    public function publicar(Request $request, int $id): JsonResponse
    {
        $this->exigirPerfil($request, ['gestora', 'admin']);
        $versao = VersaoTarjada::query()->with('volume.dossie')->findOrFail($id);
        abort_unless($versao->volume->dossie->orgao_id === $this->orgaoDo($request), 404);
        $this->dossieVisivel($request, $versao->volume->dossie->codigo);

        return $this->regra(fn () => ['versao' => $this->tarja->publicar($versao, $request->user())->id, 'publicada' => true, 'endereco' => route('transparencia.mostrar', $versao->id)]);
    }

    public function despublicar(Request $request, int $id): JsonResponse
    {
        $this->exigirPerfil($request, ['gestora', 'admin']);
        $dados = $request->validate(['motivo' => ['required', 'string', 'max:255']]);
        $versao = VersaoTarjada::query()->with('volume.dossie')->findOrFail($id);
        abort_unless($versao->volume->dossie->orgao_id === $this->orgaoDo($request), 404);
        $this->dossieVisivel($request, $versao->volume->dossie->codigo);

        return $this->regra(fn () => ['versao' => $this->tarja->despublicar($versao, $request->user(), $dados['motivo'])->id, 'publicada' => false]);
    }

    private function pedidoDe(Request $request, string $protocolo): PedidoLai
    {
        return PedidoLai::query()->where('orgao_id', $this->orgaoDo($request))->where('protocolo', $protocolo)->firstOrFail();
    }

    private function pedido(PedidoLai $p): array
    {
        return [
            'protocolo' => $p->protocolo, 'solicitante' => $p->solicitante, 'descricao' => $p->descricao,
            'recebido_em' => $p->recebido_em->toDateString(), 'prazo_em' => $p->prazo_em->toDateString(), 'dias_restantes' => $p->aberto() ? $p->diasRestantes() : null,
            'prorrogado' => $p->prorrogado, 'situacao' => $p->situacao, 'respondido_em' => $p->respondido_em?->toDateTimeString(),
        ];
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
