<?php

namespace App\Servicos;

use App\Exceptions\RegraArquivistica;
use App\Models\Auditoria;
use App\Models\Dossie;
use App\Models\User;

/**
 * Eliminação (seções 9.4, 9.6 e 10, regra 6). O sistema só PREPARA a listagem de eliminação para a CPAD:
 * nunca descarta sozinho, e não há caminho no código que apague um dossiê a partir daqui. Permanentes,
 * documentos de valor histórico e dossiês congelados (legal hold) são recusados e o pedido fica na auditoria.
 */
class Eliminacao
{
    /** @return list<string> */
    public function motivosBloqueio(Dossie $dossie): array
    {
        return $dossie->motivosBloqueioEliminacao();
    }

    /** Inclui o dossiê na listagem que a CPAD vai avaliar. Não apaga nada. */
    public function incluirNaListagem(Dossie $dossie, User $usuario, ?string $ip = null): array
    {
        $motivos = $this->motivosBloqueio($dossie);
        if ($motivos !== []) {
            Auditoria::registrar($usuario->id, 'descarte.recusado', 'dossie:'.$dossie->codigo, ['motivos' => $motivos], $ip);
            throw new RegraArquivistica('Não pode entrar na listagem de eliminação: '.implode('; ', $motivos).'.');
        }
        Auditoria::registrar($usuario->id, 'descarte.pedido', 'dossie:'.$dossie->codigo, [
            'classe' => $dossie->classe?->codigo,
            'observacao' => 'Incluído na listagem para a CPAD. Eliminação só depois do edital de ciência.',
        ], $ip);

        return ['dossie' => $dossie->codigo, 'situacao' => 'aguardando_cpad'];
    }
}
