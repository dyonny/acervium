<?php

namespace App\Servicos\Captura;

use App\Exceptions\RegraArquivistica;
use App\Models\Auditoria;
use App\Models\Classe;
use App\Models\Dossie;
use App\Models\Fundo;
use App\Models\Orgao;
use App\Models\User;
use App\Models\Volume;
use App\Servicos\Ocr\ServicoOcr;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Envio de PDF pelo navegador (tela "Enviar documentos"): o mesmo caminho da estação de escaneamento, sem a
 * estação. Cria o dossiê (ou um volume novo num dossiê existente), guarda o PDF bruto pelo SHA-256 e pede o
 * OCR, que gera o PDF/A pesquisável. Os metadados do Decreto 10.278 que dá para saber aqui já saem preenchidos.
 *
 * - O PDF fica em entrada/web/<órgão>/<sha256>.pdf, no disco local (o worker de OCR lê dali).
 * - O mesmo PDF não entra duas vezes no mesmo órgão.
 * - Se o OCR não puder ser pedido agora, o volume fica salvo e a tela avisa.
 */
final class CapturaWeb
{
    public const GENEROS = ['Textual', 'Iconográfico', 'Cartográfico', 'Micrográfico'];

    public function __construct(private ServicoOcr $ocr)
    {
    }

    /**
     * @param  array<string, mixed>  $d  fundo_id, classe_id, natureza, numero, ano, interessado, assunto, sigilo,
     *                                   contem_dado_pessoal, contem_dado_saude, tipo_documental, data_producao, autor,
     *                                   local, genero, folhas
     * @return array{volume: Volume, aviso: string|null}
     */
    public function novoDossie(int $orgaoId, User $usuario, array $d, UploadedFile $pdf, ?string $ip = null): array
    {
        $this->fundoEClasse($orgaoId, $d);
        $caminho = $this->guardarPdf($orgaoId, $pdf);
        $volume = DB::transaction(fn () => $this->dossieComVolume($orgaoId, $usuario, $d, $caminho));

        return $this->depoisDeCriar($volume, $usuario, $ip);
    }

    /**
     * Dossiê novo com o primeiro volume, para um PDF que já está guardado (usado também pela conferência da
     * Digitalização). Chame dentro de uma transação; não pede OCR.
     *
     * @param  array<string, mixed>  $d  os mesmos campos de novoDossie
     */
    public function dossieComVolume(int $orgaoId, User $usuario, array $d, string $caminho): Volume
    {
        [$fundo, $classe] = $this->fundoEClasse($orgaoId, $d);
        $dossie = Dossie::query()->create([
            'codigo' => $this->codigo($orgaoId, $d['natureza'], $d['numero'] ?? null, (int) $d['ano']),
            'orgao_id' => $orgaoId, 'fundo_id' => $fundo->id, 'classe_id' => $classe->id,
            'natureza' => $d['natureza'], 'numero' => $d['numero'] ?? null, 'ano' => (int) $d['ano'],
            'interessado' => $d['interessado'] ?? null, 'assunto' => $d['assunto'], 'sigilo' => $d['sigilo'],
            'contem_dado_pessoal' => (bool) ($d['contem_dado_pessoal'] ?? false), 'contem_dado_saude' => (bool) ($d['contem_dado_saude'] ?? false),
        ]);

        return $this->criarVolume($dossie, $usuario, $d, $caminho);
    }

    /**
     * Volume novo num dossiê existente, para um PDF já guardado (conferência da Digitalização). Os metadados
     * que faltarem repetem os do último volume. Chame dentro de uma transação; não pede OCR.
     *
     * @param  array<string, mixed>  $d
     */
    public function volumeEmDossie(Dossie $dossie, User $usuario, array $d, string $caminho): Volume
    {
        return $this->criarVolume($dossie, $usuario, $this->herdarDoAnterior($dossie, $d), $caminho);
    }

    /** @return array{0: Fundo, 1: Classe} */
    private function fundoEClasse(int $orgaoId, array $d): array
    {
        $fundo = Fundo::query()->where('orgao_id', $orgaoId)->where('ativa', true)->find($d['fundo_id'] ?? 0);
        $classe = Classe::query()->where('orgao_id', $orgaoId)->find($d['classe_id'] ?? 0);
        if (! $fundo || ! $classe) {
            throw new RegraArquivistica('Escolha um fundo ativo e uma classe do plano de classificação deste órgão.');
        }

        return [$fundo, $classe];
    }

    /** @param  array<string, mixed>  $d */
    private function herdarDoAnterior(Dossie $dossie, array $d): array
    {
        $anterior = $dossie->volumes()->orderByDesc('numero_volume')->first();
        foreach (['tipo_documental' => 'meta_tipo_documental', 'data_producao' => 'meta_data_producao_original', 'autor' => 'meta_autor',
            'local' => 'meta_local_digitalizacao', 'genero' => 'meta_genero'] as $campo => $coluna) {
            if (blank($d[$campo] ?? null)) {
                $d[$campo] = $anterior?->{$coluna};
            }
        }

        return $d;
    }

    /**
     * Volume novo num dossiê do órgão que já existe. Os metadados que não vierem no formulário repetem os do
     * último volume do dossiê.
     *
     * @param  array<string, mixed>  $d  folhas e, opcionalmente, tipo_documental, data_producao, autor, local, genero
     * @return array{volume: Volume, aviso: string|null}
     */
    public function novoVolume(Dossie $dossie, User $usuario, array $d, UploadedFile $pdf, ?string $ip = null): array
    {
        $d = $this->herdarDoAnterior($dossie, $d);
        $caminho = $this->guardarPdf((int) $dossie->orgao_id, $pdf);
        $volume = DB::transaction(fn () => $this->criarVolume($dossie, $usuario, $d, $caminho));

        return $this->depoisDeCriar($volume, $usuario, $ip);
    }

    /** Guarda o PDF pelo SHA-256 depois de conferir que é PDF de verdade e que ainda não foi enviado. */
    private function guardarPdf(int $orgaoId, UploadedFile $pdf): string
    {
        $temp = $pdf->getRealPath();
        if ($temp === false || ! str_starts_with((string) file_get_contents($temp, false, null, 0, 5), '%PDF-')) {
            throw new RegraArquivistica('O arquivo enviado não é um PDF.');
        }
        $sha = hash_file('sha256', $temp);
        $caminho = 'entrada/web/'.$orgaoId.'/'.$sha.'.pdf';
        $repetido = Volume::query()->where('caminho_objeto', $caminho)->with('dossie:id,codigo')->first();
        if ($repetido) {
            throw new RegraArquivistica('Este PDF já foi enviado: está no dossiê '.$repetido->dossie->codigo.', volume '.$repetido->numero_volume.'.');
        }
        if (\App\Models\Captura::query()->where('orgao_id', $orgaoId)->where('sha256', $sha)->exists()) {
            throw new RegraArquivistica('Este PDF já está na Digitalização: confira-o lá, na fila de conferência.');
        }
        Storage::disk('local')->putFileAs('entrada/web/'.$orgaoId, $pdf, $sha.'.pdf');

        return $caminho;
    }

    /** @param  array<string, mixed>  $d */
    private function criarVolume(Dossie $dossie, User $usuario, array $d, string $caminho): Volume
    {
        $ultimo = $dossie->volumes()->lockForUpdate()->orderByDesc('numero_volume')->first();
        $numero = ($ultimo?->numero_volume ?? 0) + 1;
        $inicial = ($ultimo?->folha_final ?? 0) + 1;
        $folhas = (int) $d['folhas'];
        $classe = $dossie->classe;
        $orgao = Orgao::query()->find($dossie->orgao_id);
        $natureza = $dossie->natureza === 'processo' ? 'Processo' : 'Documento';
        $titulo = trim($natureza.' '.($dossie->numero ? $dossie->numero.'/' : '').$dossie->ano.' - '.$dossie->assunto);

        return Volume::query()->create([
            'dossie_id' => $dossie->id, 'numero_volume' => $numero,
            'folha_inicial' => $inicial, 'folha_final' => $inicial + $folhas - 1, 'folhas_declaradas' => $folhas,
            'caminho_objeto' => $caminho, 'status' => 'capturado',
            'meta_assunto' => mb_substr($dossie->assunto, 0, 255),
            'meta_autor' => mb_substr((string) (($d['autor'] ?? null) ?: ($orgao?->nome ?? '')), 0, 180),
            'meta_data_digitalizacao' => Carbon::now(),
            'meta_local_digitalizacao' => mb_substr((string) (($d['local'] ?? null) ?: self::localPadrao($orgao)), 0, 180),
            'meta_identificador' => mb_substr($dossie->codigo.'-V'.$numero, 0, 60),
            'meta_responsavel_digitalizacao' => mb_substr($usuario->name, 0, 120),
            'meta_titulo' => mb_substr($titulo, 0, 255),
            'meta_tipo_documental' => mb_substr((string) ($d['tipo_documental'] ?? ''), 0, 120),
            'meta_classe' => mb_substr($classe->rotulo(), 0, 160),
            'meta_data_producao_original' => mb_substr((string) ($d['data_producao'] ?? ''), 0, 30),
            'meta_destinacao_prevista' => $classe->permanente() ? 'Guarda permanente' : 'Eliminação',
            'meta_genero' => mb_substr((string) (($d['genero'] ?? null) ?: 'Textual'), 0, 60),
            'meta_prazo_guarda' => mb_substr(self::prazoGuarda($classe), 0, 120),
        ]);
    }

    /** @return array{volume: Volume, aviso: string|null} */
    private function depoisDeCriar(Volume $volume, User $usuario, ?string $ip): array
    {
        $volume->load('dossie');
        Auditoria::registrar($usuario->id, 'captura.enviado', 'volume:'.$volume->id, [
            'dossie' => $volume->dossie->codigo, 'volume' => $volume->numero_volume, 'arquivo' => basename((string) $volume->caminho_objeto),
            'folhas_declaradas' => $volume->folhas_declaradas,
        ], $ip);
        try {
            $this->ocr->solicitar($volume);

            return ['volume' => $volume, 'aviso' => null];
        } catch (RegraArquivistica|\RuntimeException $e) {
            return ['volume' => $volume, 'aviso' => 'O documento foi salvo, mas o OCR não foi pedido agora: '.$e->getMessage()];
        }
    }

    /** Código público do dossiê: PA-<número>[-<ano>] para processo numerado; senão PA/DOC-<sequência>-<ano>. */
    private function codigo(int $orgaoId, string $natureza, ?string $numero, int $ano): string
    {
        $existe = fn (string $c) => Dossie::query()->where('orgao_id', $orgaoId)->where('codigo', $c)->exists();
        $limpo = trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', (string) $numero), '-');
        if ($natureza === 'processo' && $limpo !== '') {
            // "0123/2014" vira PA-0123-2014: o ano só entra no fim se o número ainda não termina nele.
            $limpo = mb_strtoupper(mb_substr($limpo, 0, 20));
            $codigo = 'PA-'.$limpo.(str_ends_with($limpo, '-'.$ano) ? '' : '-'.$ano);
            if ($existe($codigo)) {
                throw new RegraArquivistica("Já existe o dossiê {$codigo}. Para incluir mais um volume nele, use \"Novo volume em dossiê existente\".");
            }

            return $codigo;
        }
        $prefixo = $natureza === 'processo' ? 'PA' : 'DOC';
        $seq = Dossie::query()->where('orgao_id', $orgaoId)->where('codigo', 'like', $prefixo.'-%-'.$ano)->count();
        do {
            $codigo = sprintf('%s-%04d-%d', $prefixo, ++$seq, $ano);
        } while ($existe($codigo));

        return $codigo;
    }

    public static function localPadrao(?Orgao $orgao): string
    {
        if ($orgao?->municipio) {
            return $orgao->municipio.($orgao->uf ? ' - '.$orgao->uf : '');
        }

        return (string) ($orgao?->nome_curto ?: $orgao?->nome ?: '');
    }

    public static function prazoGuarda(Classe $classe): string
    {
        if (filled($classe->prazo_descricao)) {
            return (string) $classe->prazo_descricao;
        }
        if ($classe->permanente() && $classe->prazo_corrente_anos === null) {
            return 'Guarda permanente';
        }

        return trim(($classe->prazo_corrente_anos ?? 0).' ano(s) na fase corrente + '.($classe->prazo_intermediario_anos ?? 0).' ano(s) na intermediária'
            .($classe->evento_contagem ? ', contados de: '.$classe->evento_contagem : ''));
    }
}
