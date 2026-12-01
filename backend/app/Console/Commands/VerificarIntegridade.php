<?php

namespace App\Console\Commands;

use App\Models\Orgao;
use App\Servicos\Plataforma\Preservacao;
use Illuminate\Console\Command;

/** Recalcula o hash dos PDF/A certificados de cada cliente e compara com o da certificação. Agendado toda semana. */
class VerificarIntegridade extends Command
{
    protected $signature = 'acervium:verificar-integridade';

    protected $description = 'Verifica a integridade dos volumes certificados de cada cliente';

    public function handle(Preservacao $preservacao): int
    {
        $falhou = false;
        foreach (Orgao::query()->whereNotIn('situacao', ['encerrado'])->orderBy('id')->get() as $orgao) {
            $v = $preservacao->verificarIntegridade($orgao);
            $this->info($orgao->sigla.': '.$v->conferidos.' conferido(s), '.$v->falhas.' com hash diferente, '.$v->ausentes.' ausente(s)');
            $falhou = $falhou || $v->falhas > 0;
        }

        // Código de saída diferente de zero quando há adulteração: o agendador e o monitoramento percebem.
        return $falhou ? self::FAILURE : self::SUCCESS;
    }
}
