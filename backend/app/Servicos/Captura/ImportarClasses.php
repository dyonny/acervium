<?php

namespace App\Servicos\Captura;

use App\Models\Classe;
use Illuminate\Support\Facades\DB;

/**
 * Importa o plano de classificação e a tabela de temporalidade de uma planilha CSV (separador ";" ou ",").
 * Cabeçalho obrigatório, nesta ordem ou em qualquer ordem:
 *   codigo;nome;pai;corrente;intermediario;evento;prazo;destinacao;historico
 * - pai: código da classe superior (na própria planilha ou já cadastrada), ou vazio;
 * - corrente/intermediario: anos (vazio = sem prazo);
 * - destinacao: "eliminacao" ou "guarda permanente" (aceita "eliminação" e "permanente");
 * - historico: sim/não.
 * Tudo ou nada: com qualquer erro, nada entra. Código que já existe no órgão fica como está.
 *
 * @phpstan-type Resultado array{criadas: int, existentes: int, erros: list<string>}
 */
final class ImportarClasses
{
    public const COLUNAS = ['codigo', 'nome', 'pai', 'corrente', 'intermediario', 'evento', 'prazo', 'destinacao', 'historico'];

    /** @return array{criadas: int, existentes: int, erros: list<string>} */
    public function importar(int $orgaoId, string $conteudo): array
    {
        $conteudo = preg_replace('/^\xEF\xBB\xBF/', '', $conteudo) ?? '';
        if (! mb_check_encoding($conteudo, 'UTF-8')) {
            $conteudo = mb_convert_encoding($conteudo, 'UTF-8', 'Windows-1252');
        }
        $linhas = preg_split('/\r\n|\r|\n/', trim($conteudo)) ?: [];
        if (count($linhas) < 2) {
            return ['criadas' => 0, 'existentes' => 0, 'erros' => ['A planilha precisa do cabeçalho e de pelo menos uma classe.']];
        }
        $sep = substr_count($linhas[0], ';') >= substr_count($linhas[0], ',') ? ';' : ',';
        $cab = array_map(fn ($c) => self::chave($c), str_getcsv(array_shift($linhas), $sep, '"', ''));
        $faltam = array_diff(['codigo', 'nome', 'destinacao'], $cab);
        if ($faltam !== []) {
            return ['criadas' => 0, 'existentes' => 0, 'erros' => ['Faltam as colunas: '.implode(', ', $faltam).'.']];
        }

        $existentes = Classe::query()->where('orgao_id', $orgaoId)->pluck('id', 'codigo')->all();
        $novas = [];
        $erros = [];
        $repetidas = 0;
        foreach ($linhas as $i => $linha) {
            if (trim($linha) === '') {
                continue;
            }
            $n = $i + 2;
            $v = array_combine($cab, array_pad(array_slice(str_getcsv($linha, $sep, '"', ''), 0, count($cab)), count($cab), ''));
            $v = array_map(fn ($x) => trim((string) $x), $v);
            $codigo = $v['codigo'];
            if (! preg_match('/^[A-Za-z0-9.-]{1,20}$/', $codigo)) {
                $erros[] = "Linha {$n}: código \"{$codigo}\" inválido.";

                continue;
            }
            if (isset($existentes[$codigo])) {
                $repetidas++;

                continue;
            }
            if (isset($novas[$codigo])) {
                $erros[] = "Linha {$n}: código {$codigo} repetido na planilha.";

                continue;
            }
            $destinacao = self::destinacao($v['destinacao'] ?? '');
            if ($v['nome'] === '' || mb_strlen($v['nome']) > 160) {
                $erros[] = "Linha {$n}: nome vazio ou com mais de 160 caracteres.";
            }
            if ($destinacao === null) {
                $erros[] = "Linha {$n}: destinação \"{$v['destinacao']}\" inválida (use eliminacao ou guarda permanente).";
            }
            $anos = [];
            foreach (['corrente', 'intermediario'] as $c) {
                $x = $v[$c] ?? '';
                if ($x !== '' && (! ctype_digit($x) || (int) $x > 200)) {
                    $erros[] = "Linha {$n}: prazo {$c} \"{$x}\" deve ser um número de anos.";
                }
                $anos[$c] = $x === '' ? null : (int) $x;
            }
            $novas[$codigo] = ['codigo' => $codigo, 'nome' => mb_substr($v['nome'], 0, 160), 'pai' => ($v['pai'] ?? '') ?: null,
                'prazo_corrente_anos' => $anos['corrente'], 'prazo_intermediario_anos' => $anos['intermediario'],
                'evento_contagem' => mb_substr($v['evento'] ?? '', 0, 120) ?: null, 'prazo_descricao' => mb_substr($v['prazo'] ?? '', 0, 120) ?: null,
                'destinacao' => $destinacao, 'valor_historico' => self::sim($v['historico'] ?? ''), 'linha' => $n];
        }
        foreach ($novas as $c) {
            if ($c['pai'] !== null && ! isset($novas[$c['pai']]) && ! isset($existentes[$c['pai']])) {
                $erros[] = "Linha {$c['linha']}: classe superior {$c['pai']} não existe.";
            }
        }
        if ($erros !== []) {
            return ['criadas' => 0, 'existentes' => $repetidas, 'erros' => $erros];
        }

        // Superiores antes das inferiores: ordena pela profundidade do código e depois pelo código.
        uasort($novas, fn ($a, $b) => [substr_count($a['codigo'], '.'), $a['codigo']] <=> [substr_count($b['codigo'], '.'), $b['codigo']]);
        DB::transaction(function () use ($orgaoId, $novas, &$existentes) {
            foreach ($novas as $c) {
                $paiId = $c['pai'] !== null ? $existentes[$c['pai']] ?? null : null;
                $criada = Classe::query()->create(['orgao_id' => $orgaoId, 'pai_id' => $paiId] + array_diff_key($c, ['pai' => 1, 'linha' => 1]));
                $existentes[$c['codigo']] = $criada->id;
            }
        });

        return ['criadas' => count($novas), 'existentes' => $repetidas, 'erros' => []];
    }

    private static function chave(string $c): string
    {
        $c = mb_strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', $c) ?? ''));

        return strtr($c, ['ó' => 'o', 'ç' => 'c', 'ã' => 'a', 'á' => 'a', 'é' => 'e', 'í' => 'i', 'ú' => 'u', 'ê' => 'e', ' ' => '_']);
    }

    private static function destinacao(string $v): ?string
    {
        $v = mb_strtolower(trim($v));

        return match (true) {
            in_array($v, ['eliminacao', 'eliminação', 'eliminar'], true) => 'eliminacao',
            in_array($v, ['guarda permanente', 'guarda_permanente', 'permanente', 'guarda'], true) => 'guarda_permanente',
            default => null,
        };
    }

    private static function sim(string $v): bool
    {
        return in_array(mb_strtolower(trim($v)), ['sim', 's', '1', 'x', 'yes', 'true'], true);
    }
}
