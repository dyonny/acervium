<?php

namespace App\Servicos\Estacao;

use App\Exceptions\RegraArquivistica;
use App\Models\Auditoria;
use App\Models\Lote;
use App\Models\RecebimentoEstacao;
use App\Models\User;
use App\Models\Volume;
use App\Servicos\Ocr\ServicoOcr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Do arquivo recebido da estação ao volume (seção 13, item 12; seção 7, passos 4 a 7): liga o recebimento ao
 * volume que ele digitaliza, grava o caminho do arquivo bruto no volume e pede o OCR. Nada é sobrescrito:
 * volume que já tem arquivo, volume certificado e recebimento já ligado são recusados. O lote do recebimento,
 * quando informado, precisa ser o do volume.
 */
class VincularRecebimento
{
    public function __construct(private ServicoOcr $ocr)
    {
    }

    /** @return array{volume: Volume, ocr_pedido: bool, aviso: string|null} */
    public function vincular(RecebimentoEstacao $recebimento, Volume $volume, User $usuario): array
    {
        $volume = DB::transaction(function () use ($recebimento, $volume, $usuario) {
            $recebimento = RecebimentoEstacao::query()->with('estacao')->lockForUpdate()->findOrFail($recebimento->id);
            $volume = Volume::query()->with('dossie')->lockForUpdate()->findOrFail($volume->id);
            if ($recebimento->volume_id !== null) {
                throw new RegraArquivistica('Este arquivo já foi ligado a um volume.');
            }
            if ($recebimento->estacao->orgao_id !== $volume->dossie->orgao_id) {
                throw new RegraArquivistica('O arquivo veio de estação de outro órgão.');
            }
            if ($volume->certificado()) {
                throw new RegraArquivistica('Volume certificado não recebe outro arquivo. Para documento novo, faça uma juntada.');
            }
            if ($volume->caminho_objeto) {
                throw new RegraArquivistica('Este volume já tem arquivo capturado; nada é sobrescrito.');
            }
            $lote = $recebimento->lote_codigo ? Lote::query()->where('codigo', $recebimento->lote_codigo)->first() : null;
            if ($recebimento->lote_codigo && ! $lote) {
                throw new RegraArquivistica('O lote '.$recebimento->lote_codigo.' informado pela estação não existe.');
            }
            if ($lote && $volume->lote_id && $volume->lote_id !== $lote->id) {
                throw new RegraArquivistica('O arquivo é do lote '.$lote->codigo.', mas o volume é de outro lote.');
            }

            $volume->update(['caminho_objeto' => $recebimento->caminho, 'lote_id' => $volume->lote_id ?? $lote?->id]);
            $recebimento->update(['volume_id' => $volume->id, 'vinculado_por' => $usuario->id, 'vinculado_em' => Carbon::now()]);
            Auditoria::registrar($usuario->id, 'estacao.vinculado', 'volume:'.$volume->id, [
                'dossie' => $volume->dossie->codigo, 'volume' => $volume->numero_volume, 'recebimento' => $recebimento->id, 'sha256' => $recebimento->sha256,
            ]);

            return $volume;
        });

        // O vínculo vale mesmo se o OCR não puder ser pedido agora (ex.: chave do OCR não configurada).
        try {
            $this->ocr->solicitar($volume->refresh());

            return ['volume' => $volume, 'ocr_pedido' => true, 'aviso' => null];
        } catch (RegraArquivistica|\RuntimeException $e) {
            return ['volume' => $volume, 'ocr_pedido' => false, 'aviso' => 'Arquivo ligado ao volume, mas o OCR não foi pedido: '.$e->getMessage()];
        }
    }
}
