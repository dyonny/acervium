<?php

namespace App\Http\Controllers;

use App\Exceptions\RegraArquivistica;
use App\Models\Classe;
use App\Models\Dossie;
use App\Models\Fundo;
use App\Models\Orgao;
use App\Models\Volume;
use App\Servicos\Captura\CapturaWeb;
use App\Servicos\Certificacao\ServicoCertificacao;
use App\Support\Menu;
use App\Support\OrgaoAtual;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * "Enviar documentos": envio de PDF pelo navegador (gestora, admin e operador), a fila do que foi enviado e,
 * para gestora e admin, a certificação do volume depois do OCR (com a justificativa quando as folhas não batem).
 */
class CapturaController extends Controller
{
    public function index(Request $request): View
    {
        $orgao = $this->autorizar($request);
        $situacao = $request->query('situacao', 'pendentes');
        $volumes = Volume::query()->with('dossie:id,codigo,assunto,orgao_id')
            ->whereHas('dossie', fn ($q) => $q->where('orgao_id', $orgao)->when($request->user()->fundo_id, fn ($q, $f) => $q->where('fundo_id', $f)))
            ->when($situacao === 'pendentes', fn ($q) => $q->whereNotIn('status', ['certificado', 'sem_certificacao']))
            ->when($situacao === 'certificados', fn ($q) => $q->where('status', 'certificado'))
            ->orderByDesc('id')->limit(100)->get();
        $orgaoModelo = Orgao::query()->find($orgao);

        return view('captura', [
            'fundos' => Fundo::query()->where('orgao_id', $orgao)->where('ativa', true)->when($request->user()->fundo_id, fn ($q, $f) => $q->whereKey($f))->orderBy('sigla')->get(['id', 'sigla', 'nome_curto']),
            'classes' => Classe::query()->where('orgao_id', $orgao)->orderBy('codigo')->get(['id', 'codigo', 'nome']),
            'dossies' => Dossie::query()->where('orgao_id', $orgao)->when($request->user()->fundo_id, fn ($q, $f) => $q->where('fundo_id', $f))->orderByDesc('id')->limit(300)->get(['id', 'codigo', 'assunto']),
            'volumes' => $volumes,
            'situacao' => $situacao,
            'podeCertificar' => Menu::permite($request->user(), 'estrutura'),
            'localPadrao' => CapturaWeb::localPadrao($orgaoModelo),
            'autorPadrao' => (string) $orgaoModelo?->nome,
            'maxMb' => (int) floor(min((int) config('acervium.estacao.max_kb', 512000), 100 * 1024) / 1024),
        ]);
    }

    public function novoDossie(Request $request, CapturaWeb $captura): RedirectResponse
    {
        $orgao = $this->autorizar($request);
        $d = $request->validate([
            'fundo_id' => ['required', 'integer'],
            'classe_id' => ['required', 'integer'],
            'natureza' => ['required', Rule::in(Dossie::NATUREZAS)],
            'numero' => ['nullable', 'string', 'max:30'],
            'ano' => ['required', 'integer', 'min:1800', 'max:'.((int) date('Y'))],
            'interessado' => ['nullable', 'string', 'max:180'],
            'assunto' => ['required', 'string', 'max:255'],
            'sigilo' => ['required', Rule::in(['publico', 'restrito', 'sigiloso'])],
        ] + $this->regrasVolume(true));
        if ($request->user()->fundo_id && (int) $d['fundo_id'] !== (int) $request->user()->fundo_id) {
            return back()->withInput()->withErrors(['fundo_id' => 'Você só envia documentos do seu fundo.']);
        }
        $d['contem_dado_pessoal'] = $request->boolean('contem_dado_pessoal');
        $d['contem_dado_saude'] = $request->boolean('contem_dado_saude');

        return $this->responder(fn () => $captura->novoDossie($orgao, $request->user(), $d, $request->file('pdf'), $request->ip()));
    }

    public function novoVolume(Request $request, CapturaWeb $captura): RedirectResponse
    {
        $orgao = $this->autorizar($request);
        $d = $request->validate(['dossie' => ['required', 'string', 'max:30']] + $this->regrasVolume(false));
        $dossie = Dossie::query()->where('orgao_id', $orgao)->where('codigo', mb_strtoupper(trim($d['dossie'])))
            ->when($request->user()->fundo_id, fn ($q, $f) => $q->where('fundo_id', $f))->first();
        if (! $dossie) {
            return back()->withInput()->withErrors(['dossie' => 'Dossiê '.$d['dossie'].' não encontrado neste órgão.']);
        }

        return $this->responder(fn () => $captura->novoVolume($dossie, $request->user(), $d, $request->file('pdf'), $request->ip()));
    }

    public function justificar(Request $request, Volume $volume, ServicoCertificacao $servico): RedirectResponse
    {
        $this->volumeDoOrgao($request, $volume, true);
        $d = $request->validate(['justificativa' => ['required', 'string', 'min:10', 'max:1000']]);

        return $this->executar(fn () => $servico->justificar($volume, $request->user(), $d['justificativa'], $request->ip()), 'Justificativa registrada. O volume já pode ser certificado.');
    }

    public function semCertificacao(Request $request, Volume $volume, ServicoCertificacao $servico): RedirectResponse
    {
        $this->volumeDoOrgao($request, $volume, true);
        $d = $request->validate([
            'motivo' => ['required', Rule::in(array_keys(Volume::MOTIVOS_SEM_CERTIFICACAO))],
            'observacao' => ['nullable', 'string', 'max:500'],
        ]);

        return $this->executar(fn () => $servico->arquivarSemCertificar($volume, $request->user(), $d['motivo'], $d['observacao'] ?? null, $request->ip()),
            'Volume arquivado sem certificação. Ele continua pesquisável; se precisar, ainda pode ser certificado depois.');
    }

    public function certificar(Request $request, Volume $volume, ServicoCertificacao $servico): RedirectResponse
    {
        $this->volumeDoOrgao($request, $volume, true);

        return $this->executar(fn () => $servico->certificar($volume, $request->user(), $request->ip()), 'Volume certificado.');
    }

    private function regrasVolume(bool $novoDossie): array
    {
        $maxKb = min((int) config('acervium.estacao.max_kb', 512000), 100 * 1024);

        return [
            'folhas' => ['required', 'integer', 'min:1', 'max:5000'],
            'tipo_documental' => [$novoDossie ? 'required' : 'nullable', 'string', 'max:120'],
            'data_producao' => [$novoDossie ? 'required' : 'nullable', 'string', 'max:30'],
            'autor' => ['nullable', 'string', 'max:180'],
            'local' => ['nullable', 'string', 'max:180'],
            'genero' => ['nullable', Rule::in(CapturaWeb::GENEROS)],
            'pdf' => ['required', 'file', 'mimes:pdf', 'max:'.$maxKb],
        ];
    }

    /** @param  callable(): array{volume: Volume, aviso: string|null}  $acao */
    private function responder(callable $acao): RedirectResponse
    {
        try {
            $r = $acao();
        } catch (RegraArquivistica $e) {
            return back()->withInput()->withErrors(['pdf' => $e->getMessage()]);
        }
        $v = $r['volume'];
        $msg = "Enviado: dossiê {$v->dossie->codigo}, volume {$v->numero_volume} ({$v->folhas_declaradas} folha(s) declarada(s)).";

        return redirect()->route('captura')->with('status', $r['aviso'] ? $msg.' '.$r['aviso'] : $msg.' O OCR foi pedido; o volume aparece "Em conferência" quando terminar.');
    }

    private function executar(callable $acao, string $ok): RedirectResponse
    {
        // A certificação também é feita pela coluna "Certificação" da Digitalização, que volta para lá.
        $destino = request()->input('voltar') === 'digitalizacao' ? 'digitalizacao' : 'captura';
        try {
            $acao();
        } catch (RegraArquivistica $e) {
            return redirect()->route($destino)->withErrors(['certificacao' => $e->getMessage()]);
        }

        return redirect()->route($destino)->with('status', $ok);
    }

    private function volumeDoOrgao(Request $request, Volume $volume, bool $certificar): void
    {
        $orgao = OrgaoAtual::exigir($request->user());
        abort_unless(Menu::permite($request->user(), $certificar ? 'estrutura' : 'captura'), 403);
        abort_unless((int) $volume->dossie?->orgao_id === $orgao, 404);
    }

    private function autorizar(Request $request): int
    {
        abort_unless(Menu::permite($request->user(), 'captura'), 403);

        return OrgaoAtual::exigir($request->user());
    }
}
