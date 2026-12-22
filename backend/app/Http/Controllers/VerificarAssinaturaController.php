<?php

namespace App\Http\Controllers;

use App\Models\AssinaturaVolume;
use App\Models\Orgao;
use App\Servicos\Assinatura\AssinaturaToque;
use Illuminate\View\View;

/**
 * Conferência pública de uma assinatura por toque: o QR da folha de assinaturas aponta para cá. Sem login.
 * Mostra só o necessário para conferir (documento, órgão, quem assinou, quando e o hash do PDF assinado);
 * nunca o assunto nem o conteúdo. O código tem 40 caracteres aleatórios: não dá para adivinhar outro.
 */
class VerificarAssinaturaController extends Controller
{
    public function mostrar(string $codigo): View
    {
        $assinatura = AssinaturaVolume::query()->with('volume.dossie:id,codigo,orgao_id')->where('codigo', $codigo)->first();
        abort_if($assinatura === null || $assinatura->volume?->dossie === null, 404);

        // As assinaturas que estão na folha deste PDF: a desta conferência e as anteriores ainda ativas quando ele foi
        // gerado. As que foram canceladas depois aparecem marcadas como canceladas.
        $nestePdf = AssinaturaToque::naVersaoDe($assinatura);
        $depois = AssinaturaVolume::query()->ativas()->where('volume_id', $assinatura->volume_id)->where('id', '>', $assinatura->id)->count();

        return view('publico.verificar-assinatura', [
            'assinatura' => $assinatura,
            'documento' => $assinatura->volume->dossie->codigo.' · volume '.$assinatura->volume->numero_volume,
            'orgao' => (string) (Orgao::query()->whereKey($assinatura->volume->dossie->orgao_id)->value('nome') ?? ''),
            'nestePdf' => $nestePdf,
            'depois' => $depois,
        ]);
    }
}
