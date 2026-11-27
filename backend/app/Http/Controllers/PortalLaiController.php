<?php

namespace App\Http\Controllers;

use App\Models\VersaoTarjada;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Portal LAI (seção 13, item 10): página pública, sem login, só com versões TARJADAS que um servidor
 * revisou e publicou. Só processo público e sem dado de saúde, conferido também aqui, na hora de mostrar.
 */
class PortalLaiController extends Controller
{
    public function index(Request $request): View
    {
        $termo = trim((string) $request->query('q', ''));
        $versoes = $this->publicadas()
            ->when($termo !== '', fn ($q) => $q->whereHas('volume.dossie', fn ($d) => $d->where(fn ($w) => $w
                ->where('assunto', 'like', '%'.addcslashes(mb_substr($termo, 0, 80), '%_\\').'%')
                ->orWhere('numero', 'like', '%'.addcslashes(mb_substr($termo, 0, 30), '%_\\').'%'))))
            ->latest('updated_at')->paginate(20)->withQueryString();

        return view('publico.transparencia', ['versoes' => $versoes, 'termo' => $termo]);
    }

    public function mostrar(int $id): View
    {
        $versao = $this->publicadas()->findOrFail($id);

        return view('publico.transparencia-versao', ['versao' => $versao]);
    }

    private function publicadas()
    {
        return VersaoTarjada::query()->with(['volume.dossie.fundo'])->where('publicada', true)
            ->whereHas('volume.dossie', fn ($q) => $q->where('sigilo', 'publico')->where('contem_dado_saude', false)
                // Só clientes cujo plano inclui o portal (LAI).
                ->whereIn('orgao_id', \App\Models\Orgao::query()->pluck('id')->filter(fn ($id) => \App\Support\Modulos::ativo($id, 'portal_lai'))->values()));
    }
}
