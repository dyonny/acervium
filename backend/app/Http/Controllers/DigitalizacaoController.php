<?php

namespace App\Http\Controllers;

use App\Exceptions\RegraArquivistica;
use App\Models\Captura;
use App\Models\Classe;
use App\Models\Dossie;
use App\Models\Fundo;
use App\Models\Orgao;
use App\Models\Volume;
use App\Servicos\Captura\CapturaWeb;
use App\Servicos\Captura\FilaCaptura;
use App\Support\Menu;
use App\Support\OrgaoAtual;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Digitalização (como no protótipo): o operador só envia os PDFs escaneados; o OCR lê e o sistema sugere os campos;
 * na Conferência, alguém confirma os campos ao lado do PDF e o volume nasce; depois vem a certificação.
 * Perfis: os mesmos de "captura" (gestora, admin, operador). Certificar continua com gestora e admin.
 * Usuário de uma secretaria (fundo) só vê os arquivos do seu fundo ou os que ele mesmo enviou.
 */
class DigitalizacaoController extends Controller
{
    public const MAX_ARQUIVOS = 20;

    public function index(Request $request): View
    {
        $orgao = $this->autorizar($request);
        $u = $request->user();
        $capturas = $this->capturas($request, $orgao)->whereIn('status', ['na_fila', 'ocr_falhou', 'para_conferir'])
            ->with('enviadoPor:id,name')->orderBy('id')->limit(300)->get();
        $volumes = fn () => Volume::query()->with('dossie:id,codigo,assunto,orgao_id')
            ->whereHas('dossie', fn ($q) => $q->where('orgao_id', $orgao)->when($u->fundo_id, fn ($q, $f) => $q->where('fundo_id', $f)));

        return view('digitalizacao', [
            'aguardando' => $capturas->whereIn('status', ['na_fila', 'ocr_falhou'])->values(),
            'paraConferir' => $capturas->where('status', 'para_conferir')->values(),
            'certificacao' => $volumes()->whereIn('status', ['capturado', 'em_conferencia'])->orderBy('id')->limit(100)->get(),
            'concluidos' => $volumes()->whereIn('status', ['certificado', 'sem_certificacao'])->orderByDesc('updated_at')->limit(10)->get(),
            'podeCertificar' => Menu::permite($u, 'estrutura'),
            'fundos' => $this->fundos($request, $orgao),
            'classes' => Classe::query()->where('orgao_id', $orgao)->orderBy('codigo')->get(['id', 'codigo', 'nome']),
            'maxMb' => (int) floor($this->maxKb() / 1024),
            'maxArquivos' => self::MAX_ARQUIVOS,
        ]);
    }

    public function enviar(Request $request, FilaCaptura $fila): RedirectResponse|JsonResponse
    {
        $orgao = $this->autorizar($request);
        $d = $request->validate([
            'pdfs' => ['required', 'array', 'min:1', 'max:'.self::MAX_ARQUIVOS],
            'pdfs.*' => ['required', 'file', 'mimes:pdf', 'max:'.$this->maxKb()],
            'fundo_id' => ['nullable', 'integer', Rule::exists('fundos', 'id')->where('orgao_id', $orgao)->where('ativa', true)],
            'classe_id' => ['nullable', 'integer', Rule::exists('classes', 'id')->where('orgao_id', $orgao)],
            'ano' => ['nullable', 'integer', 'min:1800', 'max:'.((int) date('Y'))],
        ]);
        $herda = ['fundo_id' => $request->user()->fundo_id ?: ($d['fundo_id'] ?? null), 'classe_id' => $d['classe_id'] ?? null, 'ano' => $d['ano'] ?? null];

        $enviados = [];
        $erros = [];
        $avisos = [];
        foreach ($request->file('pdfs') as $pdf) {
            try {
                $r = $fila->receber($orgao, $request->user(), $pdf, $herda, $request->ip());
                $enviados[] = $r['captura']->arquivo;
                if ($r['aviso']) {
                    $avisos[$r['aviso']] = true;
                }
            } catch (RegraArquivistica $e) {
                $erros[] = $e->getMessage();
            }
        }
        $msg = $enviados ? count($enviados).' arquivo(s) enviado(s). O OCR está lendo; cada um aparece em "Para conferir" quando terminar.' : null;
        if ($request->expectsJson()) {
            return response()->json(['enviados' => $enviados, 'erros' => $erros, 'avisos' => array_keys($avisos)], $enviados ? 200 : 422);
        }
        $resposta = redirect()->route('digitalizacao');
        if ($msg) {
            $resposta->with('status', trim($msg.' '.implode(' ', array_keys($avisos))));
        }

        return $erros ? $resposta->withErrors(['pdfs' => $erros]) : $resposta;
    }

    public function conferencia(Request $request, ?Captura $captura = null): View|RedirectResponse
    {
        $orgao = $this->autorizar($request);
        $fila = $this->capturas($request, $orgao)->where('status', 'para_conferir')->orderBy('id')->limit(200)->get(['id', 'arquivo', 'paginas', 'sugestoes', 'created_at']);
        if ($captura) {
            $this->daFila($request, $orgao, $captura);
            if ($captura->status !== 'para_conferir') {
                return redirect()->route('digitalizacao.conferencia')->withErrors(['captura' => 'O arquivo '.$captura->arquivo.' não está mais na fila de conferência: escolha outro na lista.']);
            }
        }
        $captura ??= $fila->first() ? Captura::query()->find($fila->first()->id) : null;
        $orgaoModelo = Orgao::query()->find($orgao);

        return view('conferencia', [
            'fila' => $fila,
            'captura' => $captura,
            'fundos' => $this->fundos($request, $orgao),
            'classes' => Classe::query()->where('orgao_id', $orgao)->orderBy('codigo')->get(['id', 'codigo', 'nome']),
            'dossies' => Dossie::query()->where('orgao_id', $orgao)->when($request->user()->fundo_id, fn ($q, $f) => $q->where('fundo_id', $f))->orderByDesc('id')->limit(300)->get(['id', 'codigo', 'assunto']),
            'autorPadrao' => (string) $orgaoModelo?->nome,
            'localPadrao' => CapturaWeb::localPadrao($orgaoModelo),
        ]);
    }

    public function conferir(Request $request, Captura $captura, FilaCaptura $fila): RedirectResponse
    {
        $orgao = $this->autorizar($request);
        $this->daFila($request, $orgao, $captura);
        $novo = ! $request->filled('dossie');
        $obrigatorioSeNovo = $novo ? 'required' : 'nullable';
        $d = $request->validate([
            'dossie' => ['nullable', 'string', 'max:30'],
            'fundo_id' => [$obrigatorioSeNovo, 'integer'],
            'classe_id' => [$obrigatorioSeNovo, 'integer'],
            'natureza' => [$obrigatorioSeNovo, Rule::in(Dossie::NATUREZAS)],
            'numero' => ['nullable', 'string', 'max:30'],
            'ano' => [$obrigatorioSeNovo, 'nullable', 'integer', 'min:1800', 'max:'.((int) date('Y'))],
            'interessado' => ['nullable', 'string', 'max:180'],
            'assunto' => [$obrigatorioSeNovo, 'nullable', 'string', 'max:255'],
            'sigilo' => [$obrigatorioSeNovo, Rule::in(['publico', 'restrito', 'sigiloso'])],
            'folhas' => ['required', 'integer', 'min:1', 'max:5000'],
            'tipo_documental' => [$obrigatorioSeNovo, 'nullable', 'string', 'max:120'],
            'data_producao' => [$obrigatorioSeNovo, 'nullable', 'string', 'max:30'],
            'autor' => ['nullable', 'string', 'max:180'],
            'local' => ['nullable', 'string', 'max:180'],
            'genero' => ['nullable', Rule::in(CapturaWeb::GENEROS)],
        ]);
        if ($novo && $request->user()->fundo_id && (int) $d['fundo_id'] !== (int) $request->user()->fundo_id) {
            return back()->withInput()->withErrors(['fundo_id' => 'Você só cadastra documentos do seu fundo: escolha o fundo da sua secretaria.']);
        }
        $d['contem_dado_pessoal'] = $request->boolean('contem_dado_pessoal');
        $d['contem_dado_saude'] = $request->boolean('contem_dado_saude');

        try {
            $volume = $fila->conferir($captura, $request->user(), $d, $request->ip());
        } catch (RegraArquivistica $e) {
            return back()->withInput()->withErrors(['conferencia' => $e->getMessage()]);
        }
        $msg = "Conferido: dossiê {$volume->dossie->codigo}, volume {$volume->numero_volume}.";
        $msg .= $volume->contagemLiberada()
            ? ' As folhas conferem; o volume está pronto para certificar.'
            : " As folhas declaradas ({$volume->folhas_declaradas}) e lidas ({$volume->folhas_lidas}) não batem: justifique a diferença na coluna Certificação.";

        return redirect()->route('digitalizacao.conferencia')->with('status', $msg);
    }

    public function pdf(Request $request, Captura $captura): StreamedResponse
    {
        $orgao = $this->autorizar($request);
        $this->daFila($request, $orgao, $captura);
        abort_unless(Storage::disk('local')->exists($captura->caminho), 404);

        return Storage::disk('local')->response($captura->caminho, 'captura-'.$captura->id.'.pdf', ['Content-Type' => 'application/pdf'], 'inline');
    }

    public function ocr(Request $request, Captura $captura, FilaCaptura $fila): RedirectResponse
    {
        $orgao = $this->autorizar($request);
        $this->daFila($request, $orgao, $captura);
        try {
            $aviso = $fila->pedirOcr($captura);
        } catch (RegraArquivistica $e) {
            return redirect()->route('digitalizacao')->withErrors(['ocr' => $e->getMessage()]);
        }

        return redirect()->route('digitalizacao')->with('status', $aviso ?? 'OCR pedido de novo para '.$captura->arquivo.'.');
    }

    public function descartar(Request $request, Captura $captura, FilaCaptura $fila): RedirectResponse
    {
        $orgao = $this->autorizar($request);
        $this->daFila($request, $orgao, $captura);
        try {
            $fila->descartar($captura, $request->user(), $request->ip());
        } catch (RegraArquivistica $e) {
            return back()->withErrors(['descartar' => $e->getMessage()]);
        }

        return back()->with('status', 'O arquivo '.$captura->arquivo.' foi descartado e apagado.');
    }

    /** @return Builder<Captura> */
    private function capturas(Request $request, int $orgao): Builder
    {
        $u = $request->user();

        return Captura::query()->where('orgao_id', $orgao)
            ->when($u->fundo_id, fn ($q, $f) => $q->where(fn ($q) => $q->where('fundo_id', $f)->orWhere('enviado_por', $u->id)));
    }

    private function daFila(Request $request, int $orgao, Captura $captura): void
    {
        abort_unless($this->capturas($request, $orgao)->whereKey($captura->id)->exists(), 404);
    }

    private function fundos(Request $request, int $orgao)
    {
        return Fundo::query()->where('orgao_id', $orgao)->where('ativa', true)
            ->when($request->user()->fundo_id, fn ($q, $f) => $q->whereKey($f))->orderBy('sigla')->get(['id', 'sigla', 'nome_curto']);
    }

    private function maxKb(): int
    {
        // Cloudflare (plano gratuito) não deixa passar requisição acima de 100 MB.
        return min((int) config('acervium.estacao.max_kb', 512000), 100 * 1024);
    }

    private function autorizar(Request $request): int
    {
        abort_unless(Menu::permite($request->user(), 'captura'), 403);

        return OrgaoAtual::exigir($request->user());
    }
}
