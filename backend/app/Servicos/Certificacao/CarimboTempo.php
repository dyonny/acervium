<?php

namespace App\Servicos\Certificacao;

/** Carimbo do tempo do volume (seção 7, passo 10). Em produção: ACT credenciada na ICP-Brasil (fora do escopo). */
interface CarimboTempo
{
    /** @return array{momento: \DateTimeInterface, token: string, autoridade: string} */
    public function carimbar(string $hashSha256): array;
}
