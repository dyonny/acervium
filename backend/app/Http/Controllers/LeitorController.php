<?php

namespace App\Http\Controllers;

use App\Exceptions\RegraArquivistica;
use App\Models\AssinaturaVolume;
use App\Models\Auditoria;
use App\Models\Dossie;
use App\Models\Pagina;
use App\Models\Volume;
use App\Servicos\Assinatura\AssinaturaToque;
use App\Support\OrgaoAtual;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Leitor do processo (como no protótipo, tela "processo"): estrutura do dossiê (volumes e peças), visor folha a
 * folha com o PDF, texto do OCR da folha, metadados do Decreto 10.278 e situação (certificado ou não).
 *
 * Mesma regra da API: o órgão do usuário e a DossiePolicy (sigilo do perfil e secretaria); sem acesso recebe o
 * mesmo 404 de um processo inexistente. Abrir o processo e abrir o PDF de um volume vão para a auditoria.
 */
class LeitorController extends Controller
{
    public function mostrar(Request $request, string $codigo): View
    {
        $dossie = $this->dossie($request, $codigo);
        $dossie->load(['fundo:id,sigla,nome_curto', 'classe', 'volumes' => fn ($q) => $q->orderBy('numero_volume'), 'volumes.pecas']);
        abort_if($dossie->volumes->isEmpty(), 404);

        $volume = $dossie->volumes->firstWhere('numero_volume', (int) $request->query('volume', 0)) ?? $dossie->volumes->first();
        $paginas = Pagina::query()->where('volume_id', $volume->id)
            ->orderBy('numero_folha')->orderByRaw("CASE WHEN lado = 'frente' THEN 0 ELSE 1 END")
            ->get(['id', 'ordem_no_pdf', 'numero_folha', 'lado', 'verso_em_branco', 'confianca_ocr', 'perfil_imagem']);
        Auditoria::registrar($request->user()->id, 'dossie.visualizado', 'dossie:'.$dossie->codigo, ['volume' => $volume->numero_volume, 'tela' => 'leitor'], $request->ip(), $request->userAgent());

        $temPdf = $this->arquivo($volume) !== null;
        $todas = AssinaturaVolume::query()->where('volume_id', $volume->id)->orderBy('assinado_em')->orderBy('id')
            ->get(['id', 'volume_id', 'usuario_id', 'nome', 'papel', 'codigo', 'assinado_em', 'caminho_pdf', 'paginas_pdf', 'paginas_folha', 'cancelada_em', 'motivo_cancelamento']);
        $assinaturas = $todas->reject->cancelada()->values();
        $ultima = $assinaturas->last();
        // A versão mais nova pode ainda trazer, na folha, a assinatura de alguém que cancelou depois: avisa na tela.
        $canceladasNaVersao = $ultima ? AssinaturaToque::naVersaoDe($ultima)->filter->cancelada()->values() : collect();
        // Como nas plataformas de assinatura: com assinatura, a tela mostra a versão assinada; o original certificado
        // continua a um clique ("Original certificado"), sem alteração.
        $temAssinada = $ultima !== null && Storage::disk('local')->exists($ultima->caminho_pdf);
        $versaoAssinada = $temAssinada && $request->query('versao') !== 'original';

        $folhas = $paginas->map(fn (Pagina $p) => [
            'folha' => $p->numero_folha, 'lado' => $p->lado, 'ordem' => $p->ordem_no_pdf, 'branco' => (bool) $p->verso_em_branco,
            'conf' => $p->confianca_ocr !== null ? (float) $p->confianca_ocr : null,
        ])->values();
        if ($versaoAssinada) {
            // A folha de assinaturas fica no fim da versão assinada: entra na navegação como "folhas" a mais.
            $daFolha = max(1, (int) ($ultima->paginas_folha ?? 1));
            $inicio = $ultima->paginas_pdf ? $ultima->paginas_pdf - $daFolha : (int) $paginas->max('ordem_no_pdf');
            for ($k = 1; $k <= $daFolha; $k++) {
                $folhas->push([
                    'folha' => $k === 1 ? 'assinaturas' : 'assinaturas-'.$k, 'lado' => null, 'ordem' => $inicio + $k, 'branco' => false,
                    'conf' => null, 'assinaturas' => true, 'rotulo' => 'Folha de assinaturas'.($daFolha > 1 ? ' ('.$k.' de '.$daFolha.')' : ''),
                ]);
            }
        }
        $folha = (string) $request->query('folha', '');

        return view('leitor', [
            'dossie' => $dossie,
            'volume' => $volume,
            'folhas' => $folhas,
            'folhaInicial' => preg_match('/^assinaturas(-\d{1,2})?$/', $folha) ? $folha : (int) $folha,
            'termo' => mb_substr(trim((string) $request->query('termo', '')), 0, 100),
            'metadados' => collect($volume->metadadosVigentes())->mapWithKeys(fn ($valor, $coluna) => [Volume::METADADOS_DECRETO[$coluna] => $valor])->all(),
            'temPdf' => $temPdf,
            'temAssinada' => $temAssinada,
            'versaoAssinada' => $versaoAssinada,
            'assinaturas' => $assinaturas,
            'canceladas' => $todas->filter->cancelada()->values(),
            'canceladasNaVersao' => $canceladasNaVersao,
            'podeCancelar' => $assinaturas->mapWithKeys(fn (AssinaturaVolume $a) => [$a->id => AssinaturaToque::podeCancelar($a, $request->user())]),
            'podeAssinar' => $temPdf && AssinaturaToque::aceitaAssinatura($volume) && ! $assinaturas->contains('usuario_id', $request->user()->id),
        ]);
    }

    public function pdf(Request $request, string $codigo, int $numero): StreamedResponse
    {
        $volume = $this->volume($request, $codigo, $numero);
        $caminho = $this->arquivo($volume);
        abort_if($caminho === null, 404);
        Auditoria::registrar($request->user()->id, 'volume.pdf_aberto', 'volume:'.$volume->id, ['dossie' => $codigo, 'volume' => $numero, 'pdfa' => $caminho === $volume->caminho_pdfa], $request->ip(), $request->userAgent());

        return Storage::disk('local')->response($caminho, $codigo.'-V'.$numero.'.pdf', ['Content-Type' => 'application/pdf'], 'inline');
    }

    /** Texto do OCR de uma página (o leitor busca ao trocar de folha; a abertura do PDF já foi auditada). */
    public function texto(Request $request, string $codigo, int $numero, int $ordem): JsonResponse
    {
        $volume = $this->volume($request, $codigo, $numero);
        $pagina = Pagina::query()->where('volume_id', $volume->id)->where('ordem_no_pdf', $ordem)->first(['texto_ocr', 'confianca_ocr']);

        return response()->json(['texto' => (string) ($pagina?->texto_ocr ?? ''), 'confianca' => $pagina?->confianca_ocr !== null ? (float) $pagina->confianca_ocr : null]);
    }

    /** Assina o volume com o desenho e a senha de quem está logado; gera a versão assinada. */
    public function assinar(Request $request, AssinaturaToque $assinaturas, string $codigo, int $numero): RedirectResponse
    {
        $volume = $this->volume($request, $codigo, $numero);
        $dados = $request->validate([
            'desenho' => ['required', 'string', 'max:600000'],
            'senha' => ['required', 'string', 'max:255'],
        ], [], ['desenho' => 'assinatura', 'senha' => 'senha']);
        $voltar = redirect()->route('leitor', ['codigo' => $codigo, 'volume' => $numero]);
        if (! Hash::check($dados['senha'], (string) $request->user()->password)) {
            return $voltar->withErrors(['assinatura' => 'A senha não confere. A assinatura não foi registrada.']);
        }
        try {
            $assinaturas->assinar($volume, $request->user(), $dados['desenho'], $request->ip(), $request->userAgent());
        } catch (RegraArquivistica $e) {
            return $voltar->withErrors(['assinatura' => $e->getMessage()]);
        }

        return $voltar->with('status', 'Assinatura registrada. A versão assinada já pode ser baixada.');
    }

    /** Cancela uma assinatura do volume (motivo e senha de quem cancela); nada é apagado. */
    public function cancelarAssinatura(Request $request, AssinaturaToque $servico, string $codigo, int $numero, int $assinatura): RedirectResponse
    {
        $volume = $this->volume($request, $codigo, $numero);
        $registro = AssinaturaVolume::query()->where('volume_id', $volume->id)->findOrFail($assinatura);
        $dados = $request->validate([
            'motivo' => ['required', 'string', 'min:5', 'max:500'],
            'senha_cancelar' => ['required', 'string', 'max:255'],
        ], [], ['motivo' => 'motivo do cancelamento', 'senha_cancelar' => 'senha']);
        $voltar = redirect()->route('leitor', ['codigo' => $codigo, 'volume' => $numero]);
        if (! Hash::check($dados['senha_cancelar'], (string) $request->user()->password)) {
            return $voltar->withErrors(['assinatura' => 'A senha não confere. A assinatura não foi cancelada.']);
        }
        try {
            $servico->cancelar($registro, $request->user(), $dados['motivo'], $request->ip(), $request->userAgent());
        } catch (RegraArquivistica $e) {
            return $voltar->withErrors(['assinatura' => $e->getMessage()]);
        }

        return $voltar->with('status', 'Assinatura de '.$registro->nome.' cancelada. Ela continua no histórico, marcada como cancelada.');
    }

    /** Versão assinada mais recente (o PDF do volume com a folha de todas as assinaturas até agora). */
    public function pdfAssinado(Request $request, string $codigo, int $numero): StreamedResponse
    {
        $volume = $this->volume($request, $codigo, $numero);
        $ultima = AssinaturaVolume::query()->ativas()->where('volume_id', $volume->id)->orderByDesc('assinado_em')->orderByDesc('id')->first();
        abort_if($ultima === null || ! Storage::disk('local')->exists($ultima->caminho_pdf), 404);
        Auditoria::registrar($request->user()->id, 'volume.pdf_assinado_aberto', 'volume:'.$volume->id, ['dossie' => $volume->dossie->codigo ?? $codigo, 'volume' => $numero, 'hash_pdf' => $ultima->hash_pdf], $request->ip(), $request->userAgent());

        return Storage::disk('local')->response($ultima->caminho_pdf, mb_strtoupper($codigo).'-V'.$numero.'-assinado.pdf', ['Content-Type' => 'application/pdf'], 'inline');
    }

    /** PDF/A do OCR quando existe; senão o PDF capturado. Só o disco local, onde a captura e o OCR gravam. */
    private function arquivo(Volume $volume): ?string
    {
        return AssinaturaToque::arquivoBase($volume);
    }

    private function volume(Request $request, string $codigo, int $numero): Volume
    {
        $dossie = $this->dossie($request, $codigo);

        return Volume::query()->where('dossie_id', $dossie->id)->where('numero_volume', $numero)->firstOrFail();
    }

    private function dossie(Request $request, string $codigo): Dossie
    {
        $usuario = $request->user();
        $dossie = Dossie::query()->where('codigo', mb_strtoupper($codigo))->where('orgao_id', OrgaoAtual::exigir($usuario))->first();
        if (! $dossie || Gate::forUser($usuario)->denies('view', $dossie)) {
            Auditoria::registrar($usuario->id, $dossie ? 'dossie.negado' : 'dossie.nao_encontrado', 'dossie:'.$codigo, ['tela' => 'leitor'], $request->ip(), $request->userAgent());
            abort(404);
        }

        return $dossie;
    }
}
