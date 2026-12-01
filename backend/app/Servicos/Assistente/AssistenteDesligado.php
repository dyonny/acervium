<?php

namespace App\Servicos\Assistente;

use App\Exceptions\RegraArquivistica;

/** Padrão: nenhuma IA externa ligada (especificação, seção 15). */
class AssistenteDesligado implements ProvedorAssistente
{
    public function nome(): string
    {
        return 'desligado';
    }

    public function propor(string $pedido, array $contexto): array
    {
        throw new RegraArquivistica('O assistente de IA está desligado. Um administrador pode ligá-lo em Configurações › OCR e IA.');
    }
}
