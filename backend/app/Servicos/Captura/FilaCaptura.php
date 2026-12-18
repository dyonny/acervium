<?php

namespace App\Servicos\Captura;

use App\Exceptions\RegraArquivistica;
use App\Models\Auditoria;
use App\Models\Captura;
use App\Models\Dossie;
use App\Models\Pagina;
use App\Models\User;
use App\Models\Volume;
use App\Servicos\Ocr\ServicoOcr;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Digitalização: escanear primeiro, cadastrar depois.
 *
 * 1. receber(): o PDF entra na fila sem nenhum campo preenchido (só o que o lote herda, se escolhido) e o OCR é pedido.
 * 2. ServicoOcr::registrarCaptura(): o texto volta e o ExtratorCampos sugere os campos.
 * 3. conferir(): alguém confere as sugestões ao lado do PDF; aí nascem o dossiê (ou o volume novo) e as páginas,
 *    já com o texto do OCR. O volume segue para a certificação como os demais.
 */
final class FilaCaptura
{
    public function __construct(private ServicoOcr $ocr, private CapturaWeb $captura)
    {
    }

    /**
     * @param  array{fundo_id?: int|null, classe_id?: int|null, ano?: int|null}  $herda
     * @return array{captura: Captura, aviso: string|null}
     */
    public function receber(int $orgaoId, User $usuario, UploadedFile $pdf, array $herda = [], ?string $ip = null): array
    {
        $nome = $pdf->getClientOriginalName();
        $temp = $pdf->getRealPath();
        if ($temp === false || ! str_starts_with((string) file_get_contents($temp, false, null, 0, 5), '%PDF-')) {
            throw new RegraArquivistica('O arquivo '.$nome.' não é um PDF: escaneie de novo salvando em PDF.');
        }
        $sha = hash_file('sha256', $temp);
        $caminho = 'entrada/web/'.$orgaoId.'/'.$sha.'.pdf';
        if ($c = Captura::query()->where('orgao_id', $orgaoId)->where('sha256', $sha)->first()) {
            throw new RegraArquivistica('O arquivo '.$nome.' já foi enviado ('.$c->arquivo.', '.mb_strtolower(Captura::STATUS[$c->status] ?? $c->status).'): não é preciso enviar de novo.');
        }
        if ($v = Volume::query()->where('caminho_objeto', $caminho)->with('dossie:id,codigo')->first()) {
            throw new RegraArquivistica('O arquivo '.$nome.' já está no acervo (dossiê '.$v->dossie->codigo.', volume '.$v->numero_volume.'): não é preciso enviar de novo.');
        }
        Storage::disk('local')->putFileAs('entrada/web/'.$orgaoId, $pdf, $sha.'.pdf');

        $captura = Captura::query()->create([
            'orgao_id' => $orgaoId, 'enviado_por' => $usuario->id,
            'arquivo' => mb_substr($nome ?: $sha.'.pdf', 0, 180),
            'caminho' => $caminho, 'sha256' => $sha, 'bytes' => (int) $pdf->getSize(),
            'fundo_id' => $herda['fundo_id'] ?? null, 'classe_id' => $herda['classe_id'] ?? null, 'ano' => $herda['ano'] ?? null,
            'status' => 'na_fila',
        ]);
        Auditoria::registrar($usuario->id, 'captura.recebida', 'captura:'.$captura->id, ['arquivo' => $captura->arquivo, 'bytes' => $captura->bytes], $ip);

        return ['captura' => $captura, 'aviso' => $this->pedirOcr($captura)];
    }

    /** Pede (ou pede de novo) o OCR. Devolve um aviso quando a fila de OCR está fora do ar. */
    public function pedirOcr(Captura $captura): ?string
    {
        if (! in_array($captura->status, ['na_fila', 'ocr_falhou'], true)) {
            throw new RegraArquivistica('Este arquivo já passou pelo OCR: confira-o na fila de conferência.');
        }
        $captura->update(['status' => 'na_fila', 'erro' => null]);
        try {
            $this->ocr->solicitarCaptura($captura);

            return null;
        } catch (Throwable $e) {
            $captura->update(['status' => 'ocr_falhou', 'erro' => 'O OCR não pôde ser pedido: '.mb_substr($e->getMessage(), 0, 300)]);

            return 'O arquivo foi salvo, mas o OCR não foi pedido agora: use "Tentar o OCR de novo" daqui a pouco.';
        }
    }

    /**
     * Confirma os campos e cria o dossiê novo (ou o volume novo num dossiê existente) com as páginas e o texto do OCR.
     *
     * @param  array<string, mixed>  $d  campos de CapturaWeb::novoDossie, ou "dossie" (código) para volume novo
     */
    public function conferir(Captura $captura, User $usuario, array $d, ?string $ip = null): Volume
    {
        $volume = DB::transaction(function () use ($captura, $usuario, $d) {
            $captura = Captura::query()->lockForUpdate()->findOrFail($captura->id);
            if ($captura->status !== 'para_conferir') {
                throw new RegraArquivistica('Este arquivo não está mais na fila de conferência: atualize a página.');
            }
            if (filled($d['dossie'] ?? null)) {
                $dossie = Dossie::query()->where('orgao_id', $captura->orgao_id)->where('codigo', mb_strtoupper(trim((string) $d['dossie'])))
                    ->when($usuario->fundo_id, fn ($q, $f) => $q->where('fundo_id', $f))->first();
                if (! $dossie) {
                    throw new RegraArquivistica('O dossiê '.$d['dossie'].' não foi encontrado: confira o código ou deixe o campo em branco para criar um dossiê novo.');
                }
                $volume = $this->captura->volumeEmDossie($dossie, $usuario, $d, $captura->caminho);
            } else {
                $volume = $this->captura->dossieComVolume($captura->orgao_id, $usuario, $d, $captura->caminho);
            }
            $this->paginasDoOcr($volume, $captura);
            $captura->update(['status' => 'conferido', 'volume_id' => $volume->id, 'conferido_por' => $usuario->id, 'conferido_em' => now()]);

            return $volume;
        });
        $volume->load('dossie');
        Auditoria::registrar($usuario->id, 'captura.conferida', 'volume:'.$volume->id, [
            'captura' => $captura->id, 'dossie' => $volume->dossie->codigo, 'volume' => $volume->numero_volume,
            'folhas_declaradas' => $volume->folhas_declaradas, 'folhas_lidas' => $volume->folhas_lidas,
        ], $ip);

        return $volume;
    }

    /** Tira o arquivo da fila e apaga o PDF (ex.: enviado por engano). Arquivo já conferido não sai por aqui. */
    public function descartar(Captura $captura, User $usuario, ?string $ip = null): void
    {
        if ($captura->status === 'conferido') {
            throw new RegraArquivistica('Este arquivo já virou volume do acervo e não pode ser descartado aqui.');
        }
        Storage::disk('local')->delete($captura->caminho);
        if ($captura->caminho_pdfa) {
            Storage::disk('local')->delete($captura->caminho_pdfa);
        }
        Auditoria::registrar($usuario->id, 'captura.descartada', 'captura:'.$captura->id, ['arquivo' => $captura->arquivo, 'sha256' => $captura->sha256], $ip);
        $captura->delete();
    }

    /** Cada página do PDF vira a frente de uma folha, com o texto do OCR; as folhas lidas são as páginas. */
    private function paginasDoOcr(Volume $volume, Captura $captura): void
    {
        $agora = now();
        $linhas = [];
        foreach ($captura->paginasTexto() as $p) {
            $ordem = (int) ($p['ordem'] ?? 0);
            if ($ordem >= 1) {
                $linhas[] = ['volume_id' => $volume->id, 'ordem_no_pdf' => $ordem, 'numero_folha' => $volume->folha_inicial + $ordem - 1,
                    'lado' => 'frente', 'verso_em_branco' => false, 'texto_ocr' => (string) ($p['texto'] ?? ''),
                    'confianca_ocr' => $p['confianca'] ?? null, 'created_at' => $agora, 'updated_at' => $agora];
            }
        }
        foreach (array_chunk($linhas, 200) as $bloco) {
            Pagina::query()->insert($bloco);
        }
        $volume->update([
            'folhas_lidas' => count($linhas),
            'ocr_motor' => $captura->ocr_motor, 'ocr_idioma' => config('acervium.ocr.idioma', 'por'), 'ocr_em' => $captura->ocr_em,
            'caminho_pdfa' => $captura->caminho_pdfa,
            'status' => 'em_conferencia',
            'nato_digital' => (bool) $captura->sugestao('nato_digital'),
        ]);
    }
}
