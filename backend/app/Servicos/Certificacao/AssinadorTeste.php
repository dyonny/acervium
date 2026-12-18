<?php

namespace App\Servicos\Certificacao;

use RuntimeException;

/**
 * Assinador de TESTE: assinatura RSA-SHA256 destacada sobre o hash do volume, com certificado
 * autoassinado. Não é PAdES nem ICP-Brasil e não vale como equivalência ao original (seção 9.3);
 * serve para exercitar o fluxo. Certificado e senha vêm do .env (ACERVIUM_CERT_*); sem eles, um par
 * de chaves é gerado em memória a cada execução. Nada disso é gravado no repositório.
 */
class AssinadorTeste implements Assinador
{
    private ?\OpenSSLAsymmetricKey $chave = null;

    private ?string $certificadoPem = null;

    public function __construct(private ?string $arquivoCertificado = null, private ?string $arquivoChave = null, private ?string $senha = null)
    {
    }

    public function assinar(string $hashSha256): array
    {
        $this->carregar();
        if (! openssl_sign($hashSha256, $assinatura, $this->chave, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Não foi possível assinar com o certificado de teste.');
        }
        $dados = openssl_x509_parse($this->certificadoPem) ?: [];

        return [
            'tipo' => 'teste',
            'observacao' => 'Assinatura de TESTE (RSA-SHA256 destacada, certificado autoassinado). Não é PAdES nem ICP-Brasil.',
            'algoritmo' => 'RSA-SHA256',
            'titular' => $dados['subject']['CN'] ?? 'Acervium teste',
            'serie_certificado' => $dados['serialNumberHex'] ?? null,
            'certificado' => $this->certificadoPem,
            'assinatura' => base64_encode($assinatura),
        ];
    }

    public function verificar(string $hashSha256, array $info): bool
    {
        $publica = openssl_pkey_get_public($info['certificado'] ?? '');

        return $publica !== false && openssl_verify($hashSha256, base64_decode($info['assinatura'] ?? '', true) ?: '', $publica, OPENSSL_ALGO_SHA256) === 1;
    }

    private function carregar(): void
    {
        if ($this->chave !== null) {
            return;
        }
        if ($this->arquivoCertificado && $this->arquivoChave) {
            $this->certificadoPem = (string) file_get_contents($this->arquivoCertificado);
            $chave = openssl_pkey_get_private((string) file_get_contents($this->arquivoChave), (string) $this->senha);
            if ($chave === false) {
                throw new RuntimeException('Chave do certificado de teste inválida ou senha errada.');
            }
            $this->chave = $chave;

            return;
        }

        $opcoes = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'digest_alg' => 'sha256'];
        if ($cnf = self::arquivoOpenssl()) {
            $opcoes['config'] = $cnf;
        }
        $chave = openssl_pkey_new($opcoes);
        $csr = $chave ? openssl_csr_new(['commonName' => 'Acervium - certificado de TESTE', 'organizationName' => 'Demonstração'], $chave, $opcoes) : false;
        $cert = $csr ? openssl_csr_sign($csr, null, $chave, 1, $opcoes, random_int(1, PHP_INT_MAX)) : false;
        if (! $cert || ! openssl_x509_export($cert, $pem)) {
            throw new RuntimeException('Não foi possível gerar o certificado de teste (OpenSSL sem configuração).');
        }
        $this->chave = $chave;
        $this->certificadoPem = $pem;
    }

    /**
     * No Windows (XAMPP), o PHP não acha o openssl.cnf sozinho; no Linux o padrão do sistema basta. O caminho do XAMPP
     * só é procurado no Windows: no servidor, o open_basedir proíbe olhar fora da aplicação e o is_file() viraria erro.
     */
    private static function arquivoOpenssl(): ?string
    {
        $candidatos = [getenv('OPENSSL_CONF') ?: null];
        if (PHP_OS_FAMILY === 'Windows') {
            $candidatos[] = dirname(PHP_BINARY).'/extras/openssl/openssl.cnf';
        }
        foreach ($candidatos as $caminho) {
            if ($caminho && @is_file($caminho)) {
                return $caminho;
            }
        }

        return null;
    }
}
