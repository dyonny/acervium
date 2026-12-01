<?php

namespace App\Servicos\Ocr;

/**
 * Autenticidade entre o Laravel e o worker de OCR (revisão de segurança, Fase 4).
 * HMAC-SHA256 com ACERVIUM_OCR_CHAVE sobre uma linha canônica, igual ao worker
 * (worker/ocr/acervium_ocr/autenticidade.py); um teste confere os mesmos vetores nos dois lados.
 */
class AssinaturaOcr
{
    public function __construct(private string $chave)
    {
        if (strlen($chave) < 16) {
            throw new \InvalidArgumentException('Configure ACERVIUM_OCR_CHAVE com pelo menos 16 caracteres.');
        }
    }

    /** @param array<string, mixed> $pedido */
    public function assinarPedido(array $pedido): array
    {
        $linha = 'pedido|'.$pedido['volume_id'].'|'.$pedido['entrada'].'|'.$pedido['saida'].'|'.($pedido['idioma'] ?? 'por');

        return $pedido + ['assinatura' => hash_hmac('sha256', $linha, $this->chave)];
    }

    /** @param array<string, mixed> $resultado */
    public function resultadoValido(array $resultado): bool
    {
        return hash_equals($this->hmacResultado($resultado), (string) ($resultado['assinatura'] ?? ''));
    }

    /** Assina como o worker faz. Em produção quem assina é o worker; aqui serve a testes e simulações. */
    public function assinarResultado(array $resultado): array
    {
        return ['assinatura' => $this->hmacResultado($resultado)] + $resultado;
    }

    private function hmacResultado(array $resultado): string
    {
        $textos = implode("\f", array_map(fn ($p) => (string) (is_array($p) ? ($p['texto'] ?? '') : ''), (array) ($resultado['paginas'] ?? [])));
        $linha = 'resultado|'.($resultado['volume_id'] ?? '').'|'.(! empty($resultado['ok']) ? 1 : 0).'|'.hash('sha256', $textos);

        return hash_hmac('sha256', $linha, $this->chave);
    }
}
