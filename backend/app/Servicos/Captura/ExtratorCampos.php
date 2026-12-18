<?php

namespace App\Servicos\Captura;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Lê o texto do OCR e sugere os campos do cadastro (fase 1, só regras, sem IA): número e ano do processo,
 * tipo documental, data, interessado, assunto, dado pessoal ou de saúde, classe e folhas.
 *
 * Cada sugestão traz o nível de certeza, que a tela de conferência mostra:
 * - "alto": lido com marcador claro (ex.: "Processo nº 0123/2014") ou contado (folhas);
 * - "medio": achado por padrão, mas sem rótulo (ex.: primeira data do texto);
 * - "baixo": palpite (ex.: primeira linha como assunto, classe por palavras parecidas).
 * Campo sem sugestão fica de fora e aparece em destaque para preencher.
 */
final class ExtratorCampos
{
    /** Palavra no texto => tipo documental (vale a que aparece primeiro no texto). */
    private const TIPOS = [
        'nota de empenho' => 'Nota de empenho', 'folha de pagamento' => 'Folha de pagamento', 'termo aditivo' => 'Termo aditivo',
        'requerimento' => 'Requerimento', 'memorando' => 'Memorando', 'oficio' => 'Ofício', 'portaria' => 'Portaria',
        'decreto' => 'Decreto', 'contrato' => 'Contrato', 'convenio' => 'Convênio', 'parecer' => 'Parecer', 'edital' => 'Edital',
        'certidao' => 'Certidão', 'relatorio' => 'Relatório', 'declaracao' => 'Declaração', 'despacho' => 'Despacho',
        'resolucao' => 'Resolução', 'ata' => 'Ata', 'lei' => 'Lei', 'recibo' => 'Recibo', 'nota fiscal' => 'Nota fiscal',
    ];

    private const MESES = ['janeiro' => 1, 'fevereiro' => 2, 'marco' => 3, 'abril' => 4, 'maio' => 5, 'junho' => 6, 'julho' => 7,
        'agosto' => 8, 'setembro' => 9, 'outubro' => 10, 'novembro' => 11, 'dezembro' => 12];

    private const SAUDE = '/\b(CID[\s-]?\d|CID-10|prontu[aá]rio|laudo m[eé]dico|atestado m[eé]dico|diagn[oó]stico|paciente)\b/iu';

    /**
     * @param  list<string>  $paginas  texto de cada página, na ordem
     * @param  Collection<int, \App\Models\Classe>  $classes  classes do órgão (id, codigo, nome)
     * @return array<string, array{valor: mixed, nivel: string, fonte: string}>
     */
    public function extrair(array $paginas, Collection $classes): array
    {
        $texto = implode("\n", $paginas);
        // As primeiras páginas dizem o que é o documento (capa, autuação); o resto só confirma.
        $inicio = mb_substr(implode("\n", array_slice($paginas, 0, 3)), 0, 12000);
        $s = [];

        if ($paginas !== []) {
            $s['folhas'] = $this->sugestao(count($paginas), 'medio', 'páginas do PDF: confira com o papel');
        }

        if ($processo = $this->processo($inicio)) {
            $s['natureza'] = $this->sugestao('processo', 'alto', 'texto "Processo nº"');
            $s['numero'] = $this->sugestao($processo, 'alto', 'texto "Processo nº"');
        } elseif ($numero = $this->numeroDocumento($inicio)) {
            $s['natureza'] = $this->sugestao('documento_avulso', 'medio', 'documento numerado');
            $s['numero'] = $this->sugestao($numero, 'medio', 'número do documento');
        }

        $data = $this->primeiraData($inicio);
        if ($data) {
            $s['data_producao'] = $this->sugestao($data->format('d/m/Y'), 'medio', 'primeira data do texto');
        }
        if ($ano = $this->ano($s['numero']['valor'] ?? null, $data, $inicio)) {
            $s['ano'] = $ano;
        }

        if ($tipo = $this->tipoDocumental($inicio)) {
            $s['tipo_documental'] = $this->sugestao($tipo, 'medio', 'palavra no início do texto');
        }
        if ($v = $this->rotulado($inicio, '(?:interessad[oa]s?|requerente)')) {
            $s['interessado'] = $this->sugestao($v, 'alto', 'texto "Interessado:"');
        }
        if ($v = $this->rotulado($inicio, '(?:assunto|objeto|ementa)')) {
            $s['assunto'] = $this->sugestao($v, 'alto', 'texto "Assunto:"');
        } elseif ($v = $this->primeiraLinha($inicio)) {
            $s['assunto'] = $this->sugestao($v, 'baixo', 'primeira linha do texto');
        }

        if (preg_match('/\b\d{3}\.\d{3}\.\d{3}-\d{2}\b/u', $texto) || preg_match('/\b(RG|CPF)\s*(n[º°o.]*)?\s*:?\s*\d/iu', $texto)) {
            $s['contem_dado_pessoal'] = $this->sugestao(true, 'medio', 'CPF ou RG no texto');
        }
        if (preg_match(self::SAUDE, $texto)) {
            $s['contem_dado_saude'] = $this->sugestao(true, 'medio', 'termo de saúde no texto');
        }

        if ($classe = $this->classe($classes, $inicio, $s['tipo_documental']['valor'] ?? null)) {
            $s['classe_id'] = $this->sugestao($classe, 'baixo', 'nome da classe parecido com o texto');
        }

        return $s;
    }

    /** @return array{valor: mixed, nivel: string, fonte: string} */
    private function sugestao(mixed $valor, string $nivel, string $fonte): array
    {
        return ['valor' => $valor, 'nivel' => $nivel, 'fonte' => $fonte];
    }

    private function processo(string $t): ?string
    {
        if (preg_match('/processo(?:\s+administrativo)?\s*(?:n[º°o.]*|n[uú]mero)?\s*[:\-]?\s*(\d[\d.\-\/]{2,28}\d)/iu', $t, $m)) {
            return $m[1];
        }

        return null;
    }

    private function numeroDocumento(string $t): ?string
    {
        if (preg_match('/\b(?:of[ií]cio|memorando|portaria|decreto|contrato|lei|resolu[cç][aã]o|edital)\s*(?:circular\s*)?(?:n[º°o.]*|n[uú]mero)\s*[:\-]?\s*(\d[\d.\-\/]{0,28})/iu', $t, $m)) {
            return rtrim($m[1], '.-/');
        }

        return null;
    }

    private function primeiraData(string $t): ?Carbon
    {
        $achou = [];
        if (preg_match_all('/\b(\d{1,2})[\/.](\d{1,2})[\/.](\d{4})\b/u', $t, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($m as $x) {
                $achou[$x[0][1]] = [(int) $x[1][0], (int) $x[2][0], (int) $x[3][0]];
            }
        }
        if (preg_match_all('/\b(\d{1,2})º?\s+de\s+(\p{L}+)\s+de\s+(\d{4})\b/iu', $t, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($m as $x) {
                $mes = self::MESES[$this->semAcento(mb_strtolower($x[2][0]))] ?? null;
                if ($mes) {
                    $achou[$x[0][1]] = [(int) $x[1][0], $mes, (int) $x[3][0]];
                }
            }
        }
        ksort($achou);
        foreach ($achou as [$d, $mes, $a]) {
            if ($a >= 1800 && checkdate($mes, $d, $a)) {
                $data = Carbon::create($a, $mes, $d);
                if ($data->lte(Carbon::today())) {
                    return $data;
                }
            }
        }

        return null;
    }

    /** @return array{valor: int, nivel: string, fonte: string}|null */
    private function ano(?string $numero, ?Carbon $data, string $t): ?array
    {
        $atual = (int) date('Y');
        if ($numero && preg_match('/(?:^|[\/.\-])((?:18|19|20)\d{2})$/', $numero, $m) && (int) $m[1] <= $atual) {
            return $this->sugestao((int) $m[1], 'alto', 'ano no número do processo');
        }
        if ($data) {
            return $this->sugestao($data->year, 'medio', 'ano da primeira data');
        }
        if (preg_match_all('/\b((?:18|19|20)\d{2})\b/', $t, $m)) {
            $anos = array_filter(array_map('intval', $m[1]), fn ($a) => $a <= $atual);
            if ($anos) {
                $contagem = array_count_values($anos);
                arsort($contagem);

                return $this->sugestao((int) array_key_first($contagem), 'baixo', 'ano que mais aparece no texto');
            }
        }

        return null;
    }

    private function tipoDocumental(string $t): ?string
    {
        $base = $this->semAcento(mb_strtolower(mb_substr($t, 0, 3000)));
        $melhor = null;
        $posicao = PHP_INT_MAX;
        foreach (self::TIPOS as $palavra => $tipo) {
            if (preg_match('/\b'.preg_quote($palavra, '/').'\b/u', $base, $m, PREG_OFFSET_CAPTURE) && $m[0][1] < $posicao) {
                [$melhor, $posicao] = [$tipo, $m[0][1]];
            }
        }

        return $melhor;
    }

    private function rotulado(string $t, string $rotulo): ?string
    {
        if (preg_match('/(?:^|\n)[ \t]*'.$rotulo.'[ \t]*[:\-–][ \t]*([^\n]{3,})/iu', $t, $m)) {
            $v = trim((string) preg_replace('/\s+/u', ' ', $m[1]), " .;,-–");

            return $v !== '' ? mb_substr($v, 0, 180) : null;
        }

        return null;
    }

    private function primeiraLinha(string $t): ?string
    {
        foreach (preg_split('/\R/u', $t) ?: [] as $linha) {
            $linha = trim((string) preg_replace('/\s+/u', ' ', $linha));
            // Linha com cara de frase: letras de sobra, não só um cabeçalho curto.
            if (mb_strlen($linha) >= 15 && preg_match_all('/\p{L}/u', $linha) >= 10) {
                return mb_substr($linha, 0, 180);
            }
        }

        return null;
    }

    /** Classe cujo nome mais combina com o tipo documental e o início do texto (palpite: confere-se na tela). */
    private function classe(Collection $classes, string $t, ?string $tipo): ?int
    {
        $base = ' '.(string) preg_replace('/[^a-z0-9]+/', ' ', $this->semAcento(mb_strtolower(mb_substr($t, 0, 4000).' '.$tipo))).' ';
        $melhor = null;
        $pontos = 0;
        foreach ($classes as $c) {
            $palavras = array_filter(preg_split('/[^a-z0-9]+/', $this->semAcento(mb_strtolower((string) $c->nome))) ?: [], fn ($p) => strlen($p) >= 5);
            $p = 0;
            foreach (array_unique($palavras) as $palavra) {
                $p += str_contains($base, ' '.$palavra) ? 1 : 0;
            }
            if ($p > $pontos) {
                [$melhor, $pontos] = [(int) $c->id, $p];
            }
        }

        return $melhor;
    }

    private function semAcento(string $t): string
    {
        return strtr($t, ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c']);
    }
}
