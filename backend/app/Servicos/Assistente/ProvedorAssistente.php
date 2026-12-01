<?php

namespace App\Servicos\Assistente;

/**
 * Provedor do assistente de IA (seção 13, item 14). Recebe o pedido do servidor e um contexto só com
 * METADADOS de dossiês que podem sair do servidor (App\Support\Soberania) e devolve PROPOSTAS de ação.
 * Nunca executa nada: quem executa é App\Servicos\Assistente\Assistente, e só depois da aprovação humana.
 */
interface ProvedorAssistente
{
    public function nome(): string;

    /**
     * @param  list<array<string, mixed>>  $contexto  dossiês permitidos: codigo, assunto, classe, ano, sigilo, legal_hold
     * @return list<array{acao: string, alvo: string, parametros?: array<string, mixed>, justificativa: string}>
     */
    public function propor(string $pedido, array $contexto): array;
}
