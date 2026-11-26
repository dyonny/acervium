<?php

namespace App\Support;

use App\Models\ConfiguracaoOrgao;
use App\Models\Dossie;

/**
 * "Sigilosos e saúde nunca saem do servidor nacional, mesmo com IA ligada" (seção 12; decisão D2).
 * Ponto único que diz se o CONTEÚDO de um dossiê pode ir para um serviço fora do servidor (IA externa,
 * API de terceiros). Sigiloso e saúde são fixos; o órgão pode acrescentar "restrito" e "pessoal".
 * Quem chama serviço externo pergunta aqui antes; o assistente e os módulos de IA usam isto.
 */
class Soberania
{
    public static function podeSair(Dossie $dossie, ?ConfiguracaoOrgao $config = null): bool
    {
        return self::motivoRetencao($dossie, $config) === null;
    }

    public static function motivoRetencao(Dossie $dossie, ?ConfiguracaoOrgao $config = null): ?string
    {
        $config ??= ConfiguracaoOrgao::paraOrgao($dossie->orgao_id);
        $regras = $config->nuncaSai();

        return match (true) {
            in_array('sigiloso', $regras, true) && $dossie->sigilo === 'sigiloso' => 'processo sigiloso',
            in_array('saude', $regras, true) && $dossie->contem_dado_saude => 'contém dado de saúde',
            in_array('restrito', $regras, true) && $dossie->sigilo === 'restrito' => 'processo restrito (regra do órgão)',
            in_array('pessoal', $regras, true) && $dossie->contem_dado_pessoal => 'contém dado pessoal (regra do órgão)',
            default => null,
        };
    }
}
