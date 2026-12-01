<?php

namespace App\Console\Commands;

use App\Servicos\Ocr\ServicoOcr;
use Illuminate\Console\Command;
use Throwable;

/** Registra nas páginas os resultados que o worker Python devolveu na fila. Agendado a cada minuto. */
class ProcessarResultadosOcr extends Command
{
    protected $signature = 'acervium:ocr-resultados {--limite=500 : máximo de resultados por execução}';

    protected $description = 'Grava o texto do OCR (por página) devolvido pelo worker Python';

    public function handle(ServicoOcr $ocr): int
    {
        try {
            $feitos = $ocr->processarResultados((int) $this->option('limite'));
        } catch (Throwable $e) {
            // Fila fora do ar (ex.: Redis sem conexão): vai para o log, não para a auditoria do acervo.
            report($e);
            $this->error('Fila de OCR indisponível: '.mb_substr($e->getMessage(), 0, 200));

            return self::FAILURE;
        }
        $this->info($feitos.' resultado(s) de OCR processado(s).');

        return self::SUCCESS;
    }
}
