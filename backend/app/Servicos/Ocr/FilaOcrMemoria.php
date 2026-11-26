<?php

namespace App\Servicos\Ocr;

/** Fila em memória para testes e desenvolvimento sem Redis. Os testes fazem o papel do worker. */
class FilaOcrMemoria implements FilaOcr
{
    /** @var list<array<string, mixed>> */
    public array $pedidos = [];

    /** @var list<array<string, mixed>> */
    public array $resultados = [];

    public function enviarPedido(array $pedido): void
    {
        $this->pedidos[] = $pedido;
    }

    public function proximoResultado(): ?array
    {
        return array_shift($this->resultados);
    }
}
