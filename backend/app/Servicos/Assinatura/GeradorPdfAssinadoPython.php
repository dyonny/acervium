<?php

namespace App\Servicos\Assinatura;

use App\Exceptions\RegraArquivistica;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

/**
 * Gera a versão assinada com resources/assinatura/pdf_assinado.py (pikepdf, reportlab e Pillow do servidor).
 * O script recebe os dados em JSON pela entrada padrão; nada passa pela linha de comando.
 */
class GeradorPdfAssinadoPython implements GeradorPdfAssinado
{
    public function gerar(string $entrada, string $saida, array $dados): array
    {
        $processo = new Process([config('acervium.assinatura.python', 'python3'), resource_path('assinatura/pdf_assinado.py')]);
        $processo->setInput(json_encode(['entrada' => $entrada, 'saida' => $saida] + $dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $processo->setTimeout(120);

        try {
            $processo->mustRun();
        } catch (ProcessFailedException $e) {
            report($e);
            throw new RegraArquivistica('Não foi possível gerar a versão assinada do PDF. Tente de novo; se continuar, avise o suporte.');
        }
        $saidaJson = json_decode($processo->getOutput(), true);

        return [
            'paginas' => (int) ($saidaJson['paginas'] ?? 0),
            'paginas_folha' => (int) ($saidaJson['paginas_folha'] ?? 1),
        ];
    }
}
