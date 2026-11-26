<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Http\Controllers\Api\DossieController;
use App\Models\Dossie;
use App\Models\Orgao;
use App\Models\Volume;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Mesma regra de permissão das telas do acervo para os controladores das seções 12 e 13:
 * não vê = 404 igual ao de inexistente; vê mas não pode = 403. Perfil exigido também vale no servidor.
 */
trait LocalizaDossie
{
    protected function orgaoDo(Request $request): int
    {
        $id = $request->user()->orgao_id ?? Orgao::query()->value('id');
        abort_if($id === null, 404);

        return (int) $id;
    }

    /** @param list<string> $perfis */
    protected function exigirPerfil(Request $request, array $perfis): void
    {
        $u = $request->user();
        abort_unless($u && $u->ativo && in_array($u->perfil, $perfis, true), 403);
    }

    /**
     * Gestão do contrato (exportação, medição, produtividade, alertas, amostragem): enxerga o órgão inteiro,
     * inclusive sigilosos de todas as secretarias. Por isso só para quem não está preso a uma secretaria.
     *
     * @param list<string> $perfis
     */
    protected function exigirGestaoDoOrgao(Request $request, array $perfis = ['gestora', 'admin']): void
    {
        $this->exigirPerfil($request, $perfis);
        abort_unless($request->user()->fundo_id === null, 403);
    }

    protected function dossieVisivel(Request $request, string $codigo): Dossie
    {
        $dossie = Dossie::query()->where('codigo', $codigo)->where('orgao_id', $this->orgaoDo($request))->first();
        if (! $dossie || Gate::forUser($request->user())->denies('view', $dossie)) {
            abort(DossieController::naoEncontrado());
        }

        return $dossie;
    }

    protected function dossieGerivel(Request $request, string $codigo): Dossie
    {
        $dossie = $this->dossieVisivel($request, $codigo);
        abort_if(Gate::forUser($request->user())->denies('gerir', $dossie), 403);

        return $dossie;
    }

    protected function volumeDo(Dossie $dossie, int $numero): Volume
    {
        $volume = $dossie->volumes()->where('numero_volume', $numero)->first();
        if (! $volume) {
            abort(DossieController::naoEncontrado());
        }

        return $volume;
    }
}
