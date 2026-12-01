<?php

namespace App\Servicos\Exportacao;

use App\Exceptions\RegraArquivistica;
use App\Models\Auditoria;
use App\Models\Dossie;
use App\Models\Orgao;
use App\Models\PacoteExportacao;
use App\Models\User;
use App\Models\Volume;
use App\Servicos\Certificacao\Assinador;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use SimpleXMLElement;

/**
 * Exportação completa em formato aberto (seção 12): pacote BagIt 1.0 (RFC 8493) com o PDF/A certificado de
 * cada volume e os metadados em JSON e XML. Disponível para a gestão a qualquer momento e usado na
 * devolução do acervo ao fim do contrato, com o relatório que comprova o que foi entregue.
 *
 * O pacote é gravado no próprio servidor (disco "acervium.exportacao.disco"); nada sai daqui. Sigilosos entram:
 * a exportação é do próprio órgão, e quem gera precisa de perfil de gestão. Acervo grande deve rodar em fila.
 *
 * Estrutura:
 *   bagit.txt, bag-info.txt, manifest-sha256.txt, tagmanifest-sha256.txt
 *   data/<dossiê>/dossie.json
 *   data/<dossiê>/volume-<n>.pdf | .json | .xml
 */
class PacoteBagit
{
    public function __construct(private Assinador $assinador)
    {
    }

    public function gerar(int $orgaoId, User $usuario, string $finalidade = 'exportacao', ?string $ip = null): PacoteExportacao
    {
        if (! in_array($finalidade, ['exportacao', 'devolucao'], true)) {
            throw new RegraArquivistica('Finalidade inválida.');
        }
        $orgao = Orgao::query()->findOrFail($orgaoId);
        $origem = Storage::disk(config('acervium.certificacao.disco', 'local'));
        $destino = Storage::disk(config('acervium.exportacao.disco', 'local'));
        $raiz = 'exportacoes/'.$this->seguro($orgao->sigla).'/'.Carbon::now()->format('Ymd-His').'-'.$finalidade.'-'.Str::lower(Str::random(6));

        $manifesto = [];
        $bytes = 0;
        $nVolumes = 0;
        $dossies = Dossie::query()->with(['fundo', 'classe', 'volumes.versoesMetadados'])->where('orgao_id', $orgaoId)->orderBy('codigo')->get();
        $gravar = function (string $relativo, string $conteudo) use ($destino, $raiz, &$manifesto, &$bytes) {
            $destino->put($raiz.'/'.$relativo, $conteudo);
            $manifesto[$relativo] = hash('sha256', $conteudo);
            $bytes += strlen($conteudo);
        };

        foreach ($dossies as $dossie) {
            $pasta = 'data/'.$this->seguro($dossie->codigo);
            $gravar($pasta.'/dossie.json', $this->json([
                'codigo' => $dossie->codigo, 'natureza' => $dossie->natureza, 'numero' => $dossie->numero, 'ano' => $dossie->ano,
                'secretaria' => $dossie->fundo?->nome, 'classe' => $dossie->classe?->rotulo(), 'destinacao' => $dossie->classe?->destinacao,
                'assunto' => $dossie->assunto, 'interessado' => $dossie->interessado, 'sigilo' => $dossie->sigilo,
                'contem_dado_pessoal' => $dossie->contem_dado_pessoal, 'contem_dado_saude' => $dossie->contem_dado_saude, 'legal_hold' => $dossie->legal_hold,
                'volumes' => $dossie->volumes->pluck('numero_volume')->all(),
            ]));
            foreach ($dossie->volumes as $volume) {
                $nVolumes++;
                $base = $pasta.'/volume-'.$volume->numero_volume;
                $pdfIncluido = false;
                if ($volume->caminho_pdfa && $origem->exists($volume->caminho_pdfa)) {
                    // Cópia em fluxo, e o hash é calculado também em fluxo sobre o arquivo gravado.
                    $destino->writeStream($raiz.'/'.$base.'.pdf', $origem->readStream($volume->caminho_pdfa));
                    $fluxo = $destino->readStream($raiz.'/'.$base.'.pdf');
                    $ctx = hash_init('sha256');
                    hash_update_stream($ctx, $fluxo);
                    fclose($fluxo);
                    $manifesto[$base.'.pdf'] = hash_final($ctx);
                    $bytes += $destino->size($raiz.'/'.$base.'.pdf');
                    $pdfIncluido = true;
                }
                $meta = $this->metadados($volume, $pdfIncluido);
                $gravar($base.'.json', $this->json($meta));
                $gravar($base.'.xml', $this->xml($meta));
            }
        }

        ksort($manifesto);
        $linhasManifesto = implode('', array_map(fn ($arq, $h) => $h.'  '.$arq."\n", array_keys($manifesto), $manifesto));
        $bagit = "BagIt-Version: 1.0\nTag-File-Character-Encoding: UTF-8\n";
        $info = implode("\n", [
            'Source-Organization: '.str_replace(["\r", "\n"], ' ', $orgao->nome),
            'Bagging-Date: '.Carbon::now()->toDateString(),
            'Payload-Oxum: '.$bytes.'.'.count($manifesto),
            'External-Description: Acervo digital do Acervium ('.($finalidade === 'devolucao' ? 'devolução ao fim do contrato' : 'exportação completa').')',
            'Internal-Sender-Identifier: '.basename($raiz),
        ])."\n";
        $destino->put($raiz.'/bagit.txt', $bagit);
        $destino->put($raiz.'/bag-info.txt', $info);
        $destino->put($raiz.'/manifest-sha256.txt', $linhasManifesto);
        $tag = '';
        foreach (['bag-info.txt' => $info, 'bagit.txt' => $bagit, 'manifest-sha256.txt' => $linhasManifesto] as $arq => $conteudo) {
            $tag .= hash('sha256', $conteudo).'  '.$arq."\n";
        }
        $destino->put($raiz.'/tagmanifest-sha256.txt', $tag);

        $pacote = PacoteExportacao::query()->create([
            'orgao_id' => $orgaoId, 'finalidade' => $finalidade, 'caminho' => $raiz, 'hash_manifesto' => hash('sha256', $linhasManifesto),
            'dossies' => $dossies->count(), 'volumes' => $nVolumes, 'bytes' => $bytes, 'gerado_por' => $usuario->id,
        ]);
        Auditoria::registrar($usuario->id, $finalidade === 'devolucao' ? 'devolucao' : 'exportacao', 'pacote:'.$pacote->id, [
            'caminho' => $raiz, 'hash_manifesto' => $pacote->hash_manifesto, 'dossies' => $pacote->dossies, 'volumes' => $nVolumes, 'bytes' => $bytes,
        ], $ip);

        return $pacote;
    }

    /**
     * Relatório que comprova a devolução do acervo (seção 12; contrato de operador LGPD): o que foi entregue,
     * com o hash do manifesto, totais por secretaria e a lista de volumes com o hash de cada PDF/A, assinado.
     *
     * @return array<string, mixed>
     */
    public function relatorioDevolucao(PacoteExportacao $pacote, ?User $usuario = null): array
    {
        if ($pacote->finalidade !== 'devolucao') {
            throw new RegraArquivistica('O relatório de devolução é gerado a partir de um pacote de devolução.');
        }
        $disco = Storage::disk(config('acervium.exportacao.disco', 'local'));
        $arquivo = $pacote->caminho.'.relatorio-devolucao.json';
        if ($disco->exists($arquivo)) {
            // Gravado uma vez: o mesmo pacote sempre devolve o mesmo relatório, nunca sobrescrito.
            return json_decode($disco->get($arquivo), true, 512, JSON_THROW_ON_ERROR);
        }
        $orgao = Orgao::query()->findOrFail($pacote->orgao_id);
        // A lista vem do PACOTE (os JSON que ele contém), não do banco de hoje: o acervo pode ter mudado depois.
        $itens = [];
        foreach (array_filter(explode("\n", (string) $disco->get($pacote->caminho.'/manifest-sha256.txt'))) as $linha) {
            [, $relativo] = explode('  ', $linha, 2);
            if (preg_match('#^data/([^/]+)/volume-(\d+)\.json$#', $relativo, $m)) {
                $meta = json_decode((string) $disco->get($pacote->caminho.'/'.$relativo), true);
                $dossieMeta = json_decode((string) $disco->get($pacote->caminho.'/data/'.$m[1].'/dossie.json'), true);
                $itens[] = ['dossie' => $m[1], 'volume' => (int) $m[2], 'secretaria' => $dossieMeta['secretaria'] ?? '—',
                    'status' => $meta['status'] ?? null, 'hash_sha256' => $meta['certificacao']['hash_sha256'] ?? null];
            }
        }
        usort($itens, fn ($a, $b) => [$a['dossie'], $a['volume']] <=> [$b['dossie'], $b['volume']]);
        $porSecretaria = collect($itens)->groupBy('secretaria')
            ->map(fn ($g, $s) => ['secretaria' => (string) $s, 'dossies' => $g->pluck('dossie')->unique()->count(), 'volumes' => $g->count(), 'certificados' => $g->where('status', 'certificado')->count()])
            ->sortBy('secretaria')->values()->all();
        $corpo = [
            'titulo' => 'Relatório de devolução do acervo digital',
            'orgao' => $orgao->nome,
            'gerado_em' => Carbon::now()->toIso8601String(),
            'pacote' => ['caminho' => $pacote->caminho, 'formato' => 'BagIt 1.0 (RFC 8493)', 'hash_manifesto_sha256' => $pacote->hash_manifesto,
                'dossies' => $pacote->dossies, 'volumes' => $pacote->volumes, 'bytes' => $pacote->bytes, 'gerado_em' => $pacote->created_at?->toIso8601String()],
            'por_secretaria' => $porSecretaria,
            'volumes' => array_map(fn ($i) => array_diff_key($i, ['secretaria' => 1]), $itens),
            'declaracao' => 'O pacote acima contém a totalidade do acervo digital do órgão sob guarda do Acervium na data de geração. '
                .'A integridade de cada arquivo pode ser conferida pelo manifest-sha256.txt do pacote.',
        ];
        $hash = hash('sha256', $this->json($corpo));
        $corpo['hash_relatorio_sha256'] = $hash;
        $corpo['assinatura'] = $this->assinador->assinar($hash);
        $disco->put($arquivo, $this->json($corpo));
        Auditoria::registrar($usuario?->id, 'devolucao.relatorio', 'pacote:'.$pacote->id, ['hash_relatorio' => $hash, 'hash_manifesto' => $pacote->hash_manifesto]);

        return $corpo;
    }

    /** @return array<string, mixed> */
    private function metadados(Volume $volume, bool $pdfIncluido): array
    {
        $vigentes = $volume->metadadosVigentes();
        $rotulados = [];
        foreach (Volume::METADADOS_DECRETO as $coluna => $rotulo) {
            $valor = $vigentes[$coluna] ?? null;
            $rotulados[$rotulo] = $valor instanceof \DateTimeInterface ? $valor->format(DATE_ATOM) : $valor;
        }

        return [
            'identificador' => $volume->meta_identificador,
            'volume' => $volume->numero_volume,
            'folhas' => ['inicial' => $volume->folha_inicial, 'final' => $volume->folha_final, 'declaradas' => $volume->folhas_declaradas, 'lidas' => $volume->folhas_lidas],
            'status' => $volume->status,
            'arquivo_pdfa' => $pdfIncluido ? 'volume-'.$volume->numero_volume.'.pdf' : null,
            'metadados_decreto_10278' => $rotulados,
            'certificacao' => [
                'hash_sha256' => $volume->hash_sha256,
                'certificado_em' => $volume->certificado_em?->toIso8601String(),
                'carimbo_tempo' => $volume->carimbo_tempo?->toIso8601String(),
                'assinatura' => $volume->assinatura_info,
                'retencao_ate' => $volume->retencao_ate,
            ],
            'versoes_metadados' => $volume->versoesMetadados->map(fn ($v) => ['versao' => $v->versao, 'motivo' => $v->motivo, 'campos' => $v->campos])->all(),
            'ocr' => ['motor' => $volume->ocr_motor, 'idioma' => $volume->ocr_idioma],
        ];
    }

    private function json(array $dados): string
    {
        return json_encode($dados, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
    }

    private function xml(array $dados): string
    {
        $xml = new SimpleXMLElement('<?xml version="1.0" encoding="UTF-8"?><volume/>');
        $this->noXml($xml, $dados);

        return (string) $xml->asXML();
    }

    private function noXml(SimpleXMLElement $no, array $dados): void
    {
        foreach ($dados as $chave => $valor) {
            $nome = is_int($chave) ? 'item' : (preg_replace('/[^a-z0-9_]/', '_', Str::lower(Str::ascii((string) $chave))) ?: 'campo');
            if (ctype_digit($nome[0])) {
                $nome = 'c_'.$nome;
            }
            if (is_array($valor)) {
                $this->noXml($no->addChild($nome), $valor);

                continue;
            }
            $texto = is_bool($valor) ? ($valor ? 'true' : 'false') : (string) ($valor instanceof \DateTimeInterface ? $valor->format(DATE_ATOM) : $valor);
            // addChild com valor não escapa "&"; atribuir pelo nó escapa.
            $filho = $no->addChild($nome);
            $filho[0] = $texto;
            if (! is_int($chave) && $nome !== (string) $chave) {
                $filho->addAttribute('rotulo', (string) $chave);
            }
        }
    }

    private function seguro(string $nome): string
    {
        $limpo = preg_replace('/[^A-Za-z0-9._-]/', '_', $nome) ?? '';

        return trim($limpo, '.') === '' ? 'item-'.substr(hash('sha256', $nome), 0, 12) : $limpo;
    }
}
