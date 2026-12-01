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
        // Erro de conexão sobe como está; só o conteúdo inválido vira MensagemOcrIlegivel.
        $item = Redis::lpop($this->filaResultados);
        if (! is_string($item)) {
            return null;
        }
        try {
            $resultado = json_decode($item, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new MensagemOcrIlegivel($e->getMessage(), 0, $e);
        }
        if (! is_array($resultado)) {
            throw new MensagemOcrIlegivel('O resultado não é um objeto JSON.');
        }

        return $resultado;
    }
}
