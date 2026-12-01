<?php

namespace App\Console\Commands;

use App\Models\Orgao;
use App\Servicos\Plataforma\Preservacao;
use Illuminate\Console\Command;

/** Mede o espaço usado por cliente (painel da plataforma, preservação digital). Agendado todo dia. */
class MedirArmazenamento extends Command
{
    protected $signature = 'acervium:medir-armazenamento';

    protected $description = 'Mede o espaço de armazenamento usado por cada cliente';

    public function handle(Preservacao $preservacao): int
    {
        foreach (Orgao::query()->whereNotIn('situacao', ['encerrado'])->orderBy('id')->get() as $orgao) {
            $m = $preservacao->medir($orgao);
            $this->info($orgao->sigla.': '.$m->arquivos.' arquivo(s), '.number_format($m->bytes / 1048576, 1, ',', '.').' MB');
        }

        return self::SUCCESS;
    }
}
