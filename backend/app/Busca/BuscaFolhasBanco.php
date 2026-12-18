<?php

namespace App\Busca;

use App\Models\Pagina;
use App\Models\Peca;
use App\Models\User;
use App\Support\Acesso;
use Illuminate\Database\Eloquent\Builder;

/**
 * Busca por folha direto no banco (LIKE por termo), para a primeira versão e para os testes.
 * A permissão do dossiê é aplicada na mesma consulta, antes de casar o texto (seção 10, regra 9).
 * A tolerância a acentos e a erros de OCR fica para o OpenSearch com analisador em português.
 */
class BuscaFolhasBanco implements BuscaFolhas
{
    private const PARADAS = ['de', 'da', 'do', 'das', 'dos', 'e', 'a', 'o', 'as', 'os', 'em', 'no', 'na', 'para', 'por', 'com'];

    public function buscar(User $usuario, string $consulta, array $filtros = [], int $limite = 50): array
    {
        $termos = array_values(array_unique(array_filter(
            preg_split('/\s+/u', mb_strtolower(trim($consulta))) ?: [],
            fn ($t) => $t !== '' && ! in_array($t, self::PARADAS, true)
        )));
        if ($termos === []) {
            return ['total' => 0, 'termos' => [], 'folhas' => []];
        }

        $q = Pagina::query()
            ->join('volumes', 'volumes.id', '=', 'paginas.volume_id')
            ->join('dossies', 'dossies.id', '=', 'volumes.dossie_id')
            ->leftJoin('fundos', 'fundos.id', '=', 'dossies.fundo_id')
            ->whereNotNull('paginas.texto_ocr');
        // Permissão primeiro: o texto só é comparado dentro do que o usuário pode ver.
        Acesso::aplicarDossies($q, $usuario, 'dossies.');
        if (! empty($filtros['secretaria'])) {
            $q->where('dossies.fundo_id', (int) $filtros['secretaria']);
        }
        if (! empty($filtros['ano'])) {
            $q->where('dossies.ano', (int) $filtros['ano']);
        }
        foreach ($termos as $termo) {
            $literal = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $termo);
            $q->whereRaw('lower(paginas.texto_ocr) like ?', ['%'.$literal.'%']);
        }

        $total = (clone $q)->count();
        $linhas = $q->orderBy('dossies.codigo')->orderBy('volumes.numero_volume')->orderBy('paginas.numero_folha')->orderBy('paginas.lado')
            ->limit($limite)
            ->get(['dossies.codigo', 'dossies.numero', 'dossies.natureza', 'dossies.sigilo', 'fundos.nome_curto', 'volumes.id as volume_id', 'volumes.numero_volume', 'paginas.numero_folha', 'paginas.lado', 'paginas.texto_ocr']);

        // Peça em que cai cada folha (índice do volume), numa consulta só.
        $pecas = Peca::query()->whereIn('volume_id', $linhas->pluck('volume_id')->unique())
            ->orderBy('pagina_inicial')->get(['volume_id', 'titulo', 'pagina_inicial', 'pagina_final'])->groupBy('volume_id');

        return [
            'total' => $total,
            'termos' => $termos,
            'folhas' => $linhas->map(fn ($l) => [
                'dossie' => $l->codigo,
                'volume' => (int) $l->numero_volume,
                'folha' => (int) $l->numero_folha,
                'lado' => $l->lado,
                'rotulo' => ($l->natureza === 'processo' ? 'Processo '.$l->numero : 'Documento '.$l->codigo).', volume '.$l->numero_volume.', fl. '.$l->numero_folha.($l->lado === 'verso' ? ' v.' : ''),
                'secretaria' => $l->nome_curto,
                'sigilo' => $l->sigilo,
                'peca' => $pecas->get($l->volume_id)?->first(fn ($p) => $l->numero_folha >= $p->pagina_inicial && $l->numero_folha <= $p->pagina_final)?->titulo,
                // Trecho em volta do primeiro termo encontrado, não o começo da folha.
                'trecho' => Trecho::recortar((string) $l->texto_ocr, $termos),
            ])->all(),
        ];
    }
}
