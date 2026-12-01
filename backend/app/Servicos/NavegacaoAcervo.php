<?php

namespace App\Servicos;

use App\Models\Classe;
use App\Models\ConfiguracaoOrgao;
use App\Models\Dossie;
use App\Models\Fundo;
use App\Models\User;
use App\Support\Acesso;
use Illuminate\Support\Facades\DB;

/**
 * Navegação do acervo segundo o modelo do órgão (especificação, seção 3.1; decisão D1).
 * - folders: árvore fixa Secretaria › Série › Ano.
 * - metadata: sem árvore; devolve facetas (secretaria, série, ano) para filtrar.
 * - hybrid: pastas virtuais na ordem configurada, mais as facetas.
 * Nada é movido: a árvore é calculada dos metadados dos dossiês, já filtrados pela permissão do usuário.
 */
class NavegacaoAcervo
{
    private const COLUNAS = ['secretaria' => 'fundo_id', 'classe' => 'classe_id', 'ano' => 'ano'];

    /** @return array{modelo: string, niveis: list<string>, arvore: list<array<string, mixed>>, facetas: array<string, list<array<string, mixed>>>} */
    public function montar(User $usuario, ConfiguracaoOrgao $config): array
    {
        $niveis = $config->niveisDaArvore();
        $linhas = Acesso::aplicarDossies(Dossie::query()->where('orgao_id', $config->orgao_id), $usuario)
            ->select('fundo_id', 'classe_id', 'ano', DB::raw('count(*) as total'))
            ->groupBy('fundo_id', 'classe_id', 'ano')
            ->get()
            ->all();

        $rotulos = [
            'secretaria' => Fundo::query()->pluck('nome_curto', 'id')->all(),
            'classe' => Classe::query()->get(['id', 'codigo', 'nome'])->mapWithKeys(fn ($c) => [$c->id => $c->rotulo()])->all(),
        ];

        return [
            'modelo' => $config->organization_model,
            'niveis' => $niveis,
            'arvore' => $this->arvore($linhas, $niveis, $rotulos),
            'facetas' => $config->organization_model === 'folders' ? [] : $this->facetas($linhas, $rotulos),
        ];
    }

    /** @param list<object> $linhas */
    private function arvore(array $linhas, array $niveis, array $rotulos): array
    {
        if ($niveis === []) {
            return [];
        }
        $nivel = array_shift($niveis);
        $coluna = self::COLUNAS[$nivel];
        $grupos = [];
        foreach ($linhas as $linha) {
            $grupos[$linha->{$coluna}][] = $linha;
        }
        ksort($grupos);
        $nos = [];
        foreach ($grupos as $valor => $doGrupo) {
            $nos[] = [
                'nivel' => $nivel,
                'valor' => $valor,
                'rotulo' => (string) ($rotulos[$nivel][$valor] ?? $valor),
                'total' => array_sum(array_map(fn ($l) => (int) $l->total, $doGrupo)),
                'filhos' => $this->arvore($doGrupo, $niveis, $rotulos),
            ];
        }

        return $nos;
    }

    /** @param list<object> $linhas */
    private function facetas(array $linhas, array $rotulos): array
    {
        $facetas = [];
        foreach (self::COLUNAS as $nivel => $coluna) {
            $contagem = [];
            foreach ($linhas as $linha) {
                $contagem[$linha->{$coluna}] = ($contagem[$linha->{$coluna}] ?? 0) + (int) $linha->total;
            }
            ksort($contagem);
            $facetas[$nivel] = array_map(
                fn ($valor, $total) => ['valor' => $valor, 'rotulo' => (string) ($rotulos[$nivel][$valor] ?? $valor), 'total' => $total],
                array_keys($contagem),
                $contagem
            );
        }

        return $facetas;
    }
}
