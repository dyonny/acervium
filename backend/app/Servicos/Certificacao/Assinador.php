<?php

namespace App\Servicos\Certificacao;

/**
 * Assinatura do volume (seção 7, passo 10; seção 9.3). Em produção: PAdES com certificado ICP-Brasil
 * guardado em HSM ou KMS, implementado atrás desta mesma interface (fora do escopo desta rodada).
 */
interface Assinador
{
    /**
     * Assina o hash SHA-256 (hex) do PDF/A do volume.
     *
     * @return array<string, mixed> Dados da assinatura para volumes.assinatura_info.
     */
    public function assinar(string $hashSha256): array;

    /** Confere uma assinatura produzida por assinar(). */
    public function verificar(string $hashSha256, array $info): bool;
}
