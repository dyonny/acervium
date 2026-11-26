<?php

namespace App\Servicos\Ocr;

/**
 * Fila entre o Laravel e o worker Python de OCR (seção 7, passo 7; seção 8).
 * Pedido e resultado são JSON no formato documentado em worker/ocr/acervium_ocr/worker.py.
 */
interface FilaOcr
{
    /** @param array<string, mixed> $pedido */
    public function enviarPedido(array $pedido): void;

    /** @return array<string, mixed>|null Próximo resultado devolvido pelo worker, ou null se não houver. */
    public function proximoResultado(): ?array;
}
