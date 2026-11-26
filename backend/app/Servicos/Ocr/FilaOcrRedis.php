<?php

namespace App\Servicos\Ocr;

use Illuminate\Support\Facades\Redis;

/** Fila de produção: listas do Redis (RPUSH no pedido, LPOP no resultado). O worker usa BLPOP/RPUSH. */
class FilaOcrRedis implements FilaOcr
{
    public function __construct(private string $filaPedidos, private string $filaResultados)
    {
    }

    public function enviarPedido(array $pedido): void
    {
        Redis::rpush($this->filaPedidos, json_encode($pedido, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    public function proximoResultado(): ?array
    {
        $item = Redis::lpop($this->filaResultados);

        return is_string($item) ? json_decode($item, true, 32, JSON_THROW_ON_ERROR) : null;
    }
}
