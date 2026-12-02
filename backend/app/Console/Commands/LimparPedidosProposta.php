<?php

namespace App\Console\Commands;

use App\Models\PedidoProposta;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * LGPD: apaga os pedidos de proposta do site depois do prazo de guarda (config acervium.proposta_retencao_dias,
 * padrão 2 anos, o prazo informado na política de privacidade). Agendado todo dia às 04:00.
 */
class LimparPedidosProposta extends Command
{
    protected $signature = 'acervium:limpar-propostas';

    protected $description = 'Apaga os pedidos de proposta do site mais antigos que o prazo de guarda (LGPD)';

    public function handle(): int
    {
        $dias = max(1, (int) config('acervium.proposta_retencao_dias'));
        $limite = now()->subDays($dias);
        $apagados = PedidoProposta::query()->where('created_at', '<', $limite)->delete();

        if ($apagados > 0) {
            Log::info("Pedidos de proposta apagados pelo prazo de guarda ({$dias} dias): {$apagados}.");
        }
        $this->info("{$apagados} pedido(s) de proposta com mais de {$dias} dias apagado(s).");

        return self::SUCCESS;
    }
}
