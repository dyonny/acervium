<?php

namespace App\Console\Commands;

use App\Models\Estacao;
use App\Models\Orgao;
use Illuminate\Console\Command;

/**
 * Cadastra uma estação de escaneamento (seção 13, item 12) e mostra o segredo UMA vez, para configurar
 * no .env da estação (ACERVIUM_ESTACAO_CHAVE). O segredo fica cifrado no banco e nunca vai para o Git.
 */
class CriarEstacao extends Command
{
    protected $signature = 'acervium:estacao-criar {codigo : identificador curto, ex.: EST-SAUDE-01} {nome : nome legível} {--orgao= : sigla do órgão (obrigatória)}';

    protected $description = 'Cadastra uma estação de escaneamento e mostra o segredo dela uma única vez';

    public function handle(): int
    {
        $codigo = (string) $this->argument('codigo');
        if (! preg_match('/^[A-Za-z0-9-]{3,40}$/', $codigo)) {
            $this->error('Código inválido: use letras, números e hífen (3 a 40).');

            return self::FAILURE;
        }
        if (Estacao::query()->where('codigo', $codigo)->exists()) {
            $this->error('Já existe estação com esse código.');

            return self::FAILURE;
        }
        // Sem padrão: estação no órgão errado misturaria clientes.
        $orgao = $this->option('orgao') ? Orgao::query()->where('sigla', $this->option('orgao'))->first() : null;
        if (! $orgao) {
            $this->error('Informe o órgão com --orgao=SIGLA (sigla existente).');

            return self::FAILURE;
        }
        $chave = bin2hex(random_bytes(32));
        Estacao::query()->create(['orgao_id' => $orgao->id, 'codigo' => $codigo, 'nome' => (string) $this->argument('nome'), 'chave' => $chave]);
        $this->info('Estação '.$codigo.' cadastrada para '.$orgao->sigla.'.');
        $this->line('Configure na estação (só aparece agora):');
        $this->line('  ACERVIUM_ESTACAO_CODIGO='.$codigo);
        $this->line('  ACERVIUM_ESTACAO_CHAVE='.$chave);

        return self::SUCCESS;
    }
}
