<?php

namespace App\Servicos\Gestao;

use App\Models\Pagina;
use App\Models\User;
use App\Support\Acesso;
use Illuminate\Support\Str;

/**
 * Detecção de duplicatas por imagem e por texto (seção 13, item 5).
 *
 * - Imagem: dHash de 64 bits calculado pelo worker (worker/ocr/acervium_ocr/imagem.py). Candidatos saem de
 *   4 faixas de 16 bits (se duas imagens diferem em até 3 bits, ao menos uma faixa é igual); confirma-se
 *   pela distância de Hamming.
 * - Texto: texto do OCR normalizado (sem acento, pontuação, caixa e número da folha) com pelo menos
 *   MIN_CARACTERES; páginas com o mesmo texto normalizado são duplicatas prováveis. Grupo grande demais
 *   (formulário padrão, capa) é ignorado.
 *
 * Só compara páginas que o usuário pode ver (permissão antes da consulta). O sistema só APONTA: quem
 * decide é a conferência, e nada é apagado.
 */
class Duplicatas
{
    public const DISTANCIA_MAXIMA = 3;

    public const MIN_CARACTERES = 200;

    /** Mais páginas que isto com o mesmo texto é modelo de formulário, não cópia: o grupo é ignorado. */
    public const MAX_GRUPO_TEXTO = 10;

    /** Faixa de dHash compartilhada por mais páginas que isto é ignorada (branco, capa padrão). */
    public const MAX_GRUPO_IMAGEM = 50;

    /** @return list<array<string, mixed>> */
    public function encontrar(User $usuario, int $limite = 200): array
    {
        $paginas = Pagina::query()
            ->join('volumes', 'volumes.id', '=', 'paginas.volume_id')
            ->join('dossies', 'dossies.id', '=', 'volumes.dossie_id')
            ->tap(fn ($q) => Acesso::aplicarDossies($q, $usuario, 'dossies.'))
            ->whereNotNull('paginas.ordem_no_pdf')
            ->where(fn ($q) => $q->whereNotNull('paginas.dhash')->orWhereNotNull('paginas.texto_ocr'))
            ->get(['paginas.id', 'paginas.dhash', 'paginas.texto_ocr', 'paginas.numero_folha', 'paginas.lado', 'volumes.numero_volume', 'dossies.codigo']);

        $pares = [];
        // Imagem: faixas de 16 bits.
        $faixas = [];
        foreach ($paginas as $p) {
            if ($p->dhash) {
                for ($b = 0; $b < 4; $b++) {
                    $faixas[$b.':'.substr($p->dhash, $b * 4, 4)][] = $p;
                }
            }
        }
        foreach ($faixas as $grupo) {
            $n = count($grupo);
            if ($n > self::MAX_GRUPO_IMAGEM) {
                continue; // faixa comum demais (páginas em branco, capas): não é cópia, e o par a par explodiria
            }
            for ($i = 0; $i < $n; $i++) {
                for ($j = $i + 1; $j < $n; $j++) {
                    $d = self::hamming($grupo[$i]->dhash, $grupo[$j]->dhash);
                    if ($d <= self::DISTANCIA_MAXIMA) {
                        $this->par($pares, $grupo[$i], $grupo[$j], 'imagem', $d);
                    }
                }
            }
        }
        // Texto: mesmo texto normalizado.
        $porTexto = [];
        foreach ($paginas as $p) {
            $norm = self::normalizarTexto((string) $p->texto_ocr);
            if (mb_strlen($norm) >= self::MIN_CARACTERES) {
                $porTexto[hash('sha256', $norm)][] = $p;
            }
        }
        foreach ($porTexto as $grupo) {
            if (count($grupo) > self::MAX_GRUPO_TEXTO) {
                continue;
            }
            for ($i = 0, $n = count($grupo); $i < $n; $i++) {
                for ($j = $i + 1; $j < $n; $j++) {
                    $this->par($pares, $grupo[$i], $grupo[$j], 'texto', 0);
                }
            }
        }

        return array_slice(array_values($pares), 0, $limite);
    }

    public static function hamming(string $a, string $b): int
    {
        $x = hexdec(substr($a, 0, 8)) ^ hexdec(substr($b, 0, 8));
        $y = hexdec(substr($a, 8, 8)) ^ hexdec(substr($b, 8, 8));

        return substr_count(decbin($x), '1') + substr_count(decbin($y), '1');
    }

    public static function normalizarTexto(string $texto): string
    {
        $t = Str::lower(Str::ascii($texto));
        $t = preg_replace('/\bfolha\s+\d+\b|\bfl\.?\s*\d+\b|\bverso\b/', ' ', $t) ?? '';
        $t = preg_replace('/[^a-z0-9]+/', ' ', $t) ?? '';

        return trim(preg_replace('/\s+/', ' ', $t) ?? '');
    }

    private function par(array &$pares, $a, $b, string $criterio, int $distancia): void
    {
        [$a, $b] = $a->id < $b->id ? [$a, $b] : [$b, $a];
        $chave = $a->id.'-'.$b->id;
        $rotulo = fn ($p) => $p->codigo.', volume '.$p->numero_volume.', fl. '.$p->numero_folha.($p->lado === 'verso' ? ' v.' : '');
        if (isset($pares[$chave])) {
            $pares[$chave]['criterios'] = array_values(array_unique([...$pares[$chave]['criterios'], $criterio]));

            return;
        }
        $pares[$chave] = [
            'pagina_a' => $a->id, 'rotulo_a' => $rotulo($a),
            'pagina_b' => $b->id, 'rotulo_b' => $rotulo($b),
            'criterios' => [$criterio], 'distancia_imagem' => $criterio === 'imagem' ? $distancia : null,
        ];
    }
}
