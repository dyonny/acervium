<?php

namespace App\Console\Commands;

use App\Servicos\Ocr\ServicoOcr;
use Illuminate\Console\Command;

/** Registra nas páginas os resultados que o worker Python devolveu na fila. Agendado a cada minuto. */
class ProcessarResultadosOcr extends Command
{
    protected $signature = 'acervium:ocr-resultados {--limite=500 : máximo de resultados por execução}';

    protected $description = 'Grava o texto do OCR (por página) devolvido pelo worker Python';

    public function handle(ServicoOcr $ocr): int
    {
        $feitos = $ocr->processarResultados((int) $this->option('limite'));
        $this->info($feitos.' resultado(s) de OCR processado(s).');

        return self::SUCCESS;
    }
}
