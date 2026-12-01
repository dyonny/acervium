<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\RegraArquivistica;
use App\Http\Controllers\Api\Concerns\LocalizaDossie;
use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\Caixa;
use App\Models\Dossie;
use App\Models\DossieRelacao;
use App\Models\MovimentacaoCaixa;
use App\Servicos\Custodia\Custodia;
use App\Servicos\Custodia\LegalHold;
use App\Support\Acesso;
use App\Support\QrAssinado;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Papel original e relações (seção 13, itens 6 a 9 e 13): onde está o original, empréstimo e devolução,
 * congelamento (legal hold), dossiês por relação (fornecedor, servidor, imóvel) e leitura do QR da caixa
 * pelo celular. Ver segue a permissão do dossiê; mexer exige gestora ou admin (operador movimenta caixa).
 */
class CustodiaController extends Controller
{
    use LocalizaDossie;

    public function __construct(private Custodia $custodia, private LegalHold $legalHold)
    {
    }

    public function original(Request $request, string $codigo): JsonResponse
    {
        $dados = $this->custodia->ondeEsta($this->dossieVisivel($request, $codigo));
        // Quem retirou e o histórico são dados pessoais de servidores: só para quem cuida do papel.
        if (! in_array($request->user()->perfil, ['gestora', 'admin', 'operador'], true)) {
            unset($dados['historico']);
            $dados['emprestimo'] = $dados['emprestimo'] ? ['devolucao_prevista' => $dados['emprestimo']['devolucao_prevista'], 'atrasado' => $dados['emprestimo']['atrasado']] : null;
        }

        return response()->json($dados);
    }

    public function emprestar(Request $request, string $codigo): JsonResponse
    {
        $dados = $request->validate([
            'retirado_por' => ['required', 'string', 'min:3', 'max:120'],
            'devolucao_prevista' => ['nullable', 'date'],
            'observacao' => ['nullable', 'string', 'max:255'],
        ]);
        $dossie = $this->dossieGerivel($request, $codigo);

        return $this->regra(function () use ($dossie, $request, $dados) {
            $this->custodia->retirar($dossie, $request->user(), $dados['retirado_por'], $dados['devolucao_prevista'] ?? null, $dados['observacao'] ?? null, $request->ip());

            return $this->custodia->ondeEsta($dossie);
        }, 201);
    }

    public function devolver(Request $request, string $codigo): JsonResponse
    {
        $dados = $request->validate(['observacao' => ['nullable', 'string', 'max:255']]);
        $dossie = $this->dossieGerivel($request, $codigo);

        return $this->regra(function () use ($dossie, $request, $dados) {
            $this->custodia->devolver($dossie, $request->user(), $dados['observacao'] ?? null, $request->ip());

            return $this->custodia->ondeEsta($dossie);
        });
    }

    public function congelar(Request $request, string $codigo): JsonResponse
    {
        $dados = $request->validate(['motivo' => ['required', 'string', 'max:255'], 'referencia' => ['nullable', 'string', 'max:120']]);
        $dossie = $this->dossieGerivel($request, $codigo);

        return $this->regra(fn () => ['legal_hold' => true, 'congelamento' => $this->legalHold->congelar($dossie, $request->user(), $dados['motivo'], $dados['referencia'] ?? null, $request->ip())->id], 201);
    }

    public function liberar(Request $request, string $codigo): JsonResponse
    {
        $dados = $request->validate(['motivo' => ['required', 'string', 'max:255']]);
        $dossie = $this->dossieGerivel($request, $codigo);

        return $this->regra(fn () => ['legal_hold' => false, 'congelamento' => $this->legalHold->liberar($dossie, $request->user(), $dados['motivo'], $request->ip())->id]);
    }

    /** Dossiês por relação (seção 11): só os que o usuário pode ver; a permissão vem antes da consulta. */
    public function porRelacao(Request $request): JsonResponse
    {
        $this->exigirPerfil($request, ['gestora', 'admin', 'comissao', 'consulta']);
        $dados = $request->validate(['tipo' => ['required', 'in:'.implode(',', array_keys(DossieRelacao::TIPOS))], 'identificador' => ['required', 'string', 'max:40']]);
        $usuario = $request->user();
        $id = DossieRelacao::normalizar($dados['identificador']);
        $dossies = Acesso::aplicarDossies(Dossie::query()->with('fundo:id,sigla'), $usuario)
            ->where('orgao_id', $this->orgaoDo($request))
            ->whereHas('relacoes', fn ($q) => $q->where('tipo', $dados['tipo'])->where('identificador', $id))
            ->orderBy('ano')->orderBy('codigo')->limit(200)->get();
        $nome = DossieRelacao::query()->where('tipo', $dados['tipo'])->where('identificador', $id)->whereIn('dossie_id', $dossies->pluck('id'))->value('nome');
        // Nada do identificador (CPF, matrícula) vai para a trilha: só o tipo e um resumo irreversível.
        Auditoria::registrar($usuario->id, 'relacao.consultada', $dados['tipo'], ['identificador_hash' => substr(hash_hmac('sha256', $id, (string) config('app.key')), 0, 16), 'resultados' => $dossies->count()], $request->ip());

        return response()->json([
            'tipo' => $dados['tipo'], 'nome' => $nome, 'total' => $dossies->count(),
            'dossies' => $dossies->map(fn (Dossie $d) => ['codigo' => $d->codigo, 'assunto' => $d->assunto, 'ano' => $d->ano, 'secretaria' => $d->fundo?->sigla, 'sigilo' => $d->sigilo])->all(),
        ]);
    }

    /** Leitura do QR da caixa (aplicativo de campo, seção 13, item 13). QR forjado ou de outro tipo = 422. */
    public function caixaPorQr(Request $request): JsonResponse
    {
        $this->exigirPerfil($request, ['gestora', 'admin', 'operador']);
        $dados = $request->validate(['token' => ['required', 'string', 'max:600']]);
        try {
            $conteudo = QrAssinado::verificar($dados['token'], (string) config('acervium.qr.chave'));
        } catch (InvalidArgumentException $e) {
            Auditoria::registrar($request->user()->id, 'caixa.lida', null, ['valido' => false, 'erro' => $e->getMessage()], $request->ip());

            return response()->json(['message' => 'QR inválido: '.$e->getMessage()], 422);
        }
        if (($conteudo['t'] ?? null) !== 'cx' || ! is_string($conteudo['id'] ?? null)) {
            return response()->json(['message' => 'Este QR não é de caixa.'], 422);
        }
        $caixa = Caixa::query()->where('codigo', $conteudo['id'])->first();
        if (! $this->caixaDoUsuario($request, $caixa)) {
            return response()->json(['message' => 'Caixa não encontrada.'], 404);
        }
        Auditoria::registrar($request->user()->id, 'caixa.lida', 'caixa:'.$caixa->codigo, ['valido' => true], $request->ip());

        return response()->json($this->caixa($caixa));
    }

    public function movimentarCaixa(Request $request, string $codigo): JsonResponse
    {
        $this->exigirPerfil($request, ['gestora', 'admin', 'operador']);
        $dados = $request->validate(['tipo' => ['required', 'in:saida_para_digitalizacao,retorno_ao_arquivo,envio_para_avaliacao'], 'observacao' => ['nullable', 'string', 'max:255']]);
        $caixa = Caixa::query()->where('codigo', $codigo)->first();
        abort_unless($this->caixaDoUsuario($request, $caixa), 404);
        $situacao = ['saida_para_digitalizacao' => 'em_digitalizacao', 'retorno_ao_arquivo' => 'no_arquivo', 'envio_para_avaliacao' => 'em_avaliacao'][$dados['tipo']];
        $erro = DB::transaction(function () use ($caixa, $situacao, $dados, $request) {
            $caixa = Caixa::query()->lockForUpdate()->findOrFail($caixa->id);
            if (($caixa->situacao ?? 'no_arquivo') === 'emprestada') {
                return 'A caixa está emprestada: registre a devolução no processo antes.';
            }
            if (($caixa->situacao ?? 'no_arquivo') === $situacao) {
                return 'A caixa já está nessa situação.';
            }
            $caixa->update(['situacao' => $situacao]);
            MovimentacaoCaixa::query()->create(['caixa_id' => $caixa->id, 'tipo' => $dados['tipo'], 'usuario_id' => $request->user()->id,
                'observacao' => $dados['observacao'] ?? null, 'ocorrido_em' => Carbon::now()]);
            Auditoria::registrar($request->user()->id, 'caixa.movimentada', 'caixa:'.$caixa->codigo, ['movimentacao' => $dados['tipo']], $request->ip());

            return null;
        });
        if ($erro !== null) {
            return response()->json(['message' => $erro], 422);
        }

        return response()->json($this->caixa($caixa->refresh()), 201);
    }

    /** Caixa sem órgão (cadastro antigo) não é de ninguém: negada. Usuário de secretaria só vê as dela. */
    private function caixaDoUsuario(Request $request, ?Caixa $caixa): bool
    {
        $u = $request->user();

        return $caixa !== null && $caixa->orgao_id !== null && $caixa->orgao_id === $this->orgaoDo($request)
            && ($u->fundo_id === null || $caixa->fundo_id === $u->fundo_id);
    }

    private function caixa(Caixa $caixa): array
    {
        return [
            'codigo' => $caixa->codigo, 'endereco' => $caixa->endereco(), 'situacao' => $caixa->situacao ?? 'no_arquivo',
            'secretaria' => $caixa->fundo?->sigla,
            'movimentacoes' => $caixa->movimentacoes()->with('usuario:id,name')->limit(10)->get()->map(fn ($m) => [
                'tipo' => $m->tipo, 'quando' => $m->ocorrido_em?->toDateTimeString(), 'por' => $m->usuario?->name, 'observacao' => $m->observacao,
            ])->all(),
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
