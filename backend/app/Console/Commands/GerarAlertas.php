<?php

namespace App\Console\Commands;

use App\Models\Orgao;
use App\Servicos\Gestao\Alertas;
use Illuminate\Console\Command;

/** Gera os alertas de prazo de todos os órgãos (seção 13, item 11). Agendado todo dia às 6h. */
class GerarAlertas extends Command
{
    protected $signature = 'acervium:alertas';

    protected $description = 'Gera alertas de prazo de guarda, pedidos LAI e originais emprestados';

    public function handle(Alertas $alertas): int
    {
        foreach (Orgao::query()->orderBy('id')->get() as $orgao) {
            $porTipo = $alertas->gerar($orgao->id);
            $this->info($orgao->sigla.': '.array_sum($porTipo).' alerta(s) aberto(s) '.json_encode($porTipo, JSON_UNESCAPED_UNICODE));
        }

        return self::SUCCESS;
    }
}
