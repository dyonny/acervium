<?php

namespace App\Servicos\Lai;

use App\Exceptions\RegraArquivistica;
use App\Models\Auditoria;
use App\Models\PedidoLai;
use App\Models\User;
use App\Models\VersaoTarjada;
use App\Models\Volume;

/**
 * Tarja automática para a LAI e o portal (seção 9.8, 9.9 e seção 13, item 10).
 *
 * Procura no texto do OCR, folha por folha, dados pessoais e de saúde e troca cada ocorrência por
 * "[tarjado: TIPO]": CPF, RG, e-mail, telefone, cartão do SUS e CID. A versão tarjada é um artefato NOVO
 * (o volume certificado nunca muda) e só vai ao portal depois que um servidor revisa e publica: a tarja
 * automática reduz o trabalho, não substitui a revisão. Processo sigiloso não gera versão pública.
 */
class Tarja
{
    /** @var array<string, string> tipo => expressão (a ordem importa: o mais específico primeiro) */
    public const PADROES = [
        'E-mail' => '/[A-Za-z0-9._%+\-]+\s?@\s?[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/u',
        'Cartão SUS' => '/\b[1-2789]\d{2}[\s.]?\d{4}[\s.]?\d{4}[\s.]?\d{4}\b/u',
        // CPF com pontuação, espaço ou quebra de linha entre os grupos; 11 dígitos soltos só com DV válido.
        'CPF' => '/\b\d{3}[.\s]{1,2}\d{3}[.\s]{1,2}\d{3}\s?[-\s]\s?\d{2}\b|\b\d{11}\b/u',
        'RG' => '/\bRG\b[\s:nº°.]*[\dXx.\-]{5,14}/iu',
        'Telefone' => '/(?:\+55\s?)?\(?\b\d{2}\)?[\s-]?9?\d{4}[\s-]\d{4}\b|(?:\+55\s?)?\(\d{2}\)\s?9?\d{4}-?\d{4}\b|\b\d{2}9\d{8}\b|\b9?\d{4}-\d{4}\b/u',
        'CID' => '/\bCID(?:-?10)?[\s:]*[A-TV-Z]\d{2}(?:\.\d)?\b/iu',
    ];

    /** Código CID solto (ex.: "J45.0"): só tarjado em dossiê marcado com dado de saúde, para não pegar outros códigos. */
    public const CID_ISOLADO = '/\b[A-TV-Z]\d{2}\.\d\b/u';

    /**
     * @return array{texto: string, ocorrencias: array<string, int>}
     */
    public function tarjar(string $texto, bool $saude = false): array
    {
        // Byte inválido do OCR faria as expressões com /u falharem: saneia antes e, se ainda falhar, PARA.
        $texto = mb_scrub($texto, 'UTF-8');
        $ocorrencias = [];
        $padroes = self::PADROES + ($saude ? ['CID isolado' => self::CID_ISOLADO] : []);
        foreach ($padroes as $tipo => $padrao) {
            $rotulo = $tipo === 'CID isolado' ? 'CID' : $tipo;
            $resultado = preg_replace_callback($padrao, function (array $m) use ($tipo, $rotulo, &$ocorrencias) {
                if ($tipo === 'CPF' && preg_match('/^\d{11}$/', $m[0]) && ! self::cpfValido($m[0])) {
                    return $m[0]; // 11 dígitos soltos só são CPF se o dígito verificador conferir
                }
                $ocorrencias[$rotulo] = ($ocorrencias[$rotulo] ?? 0) + 1;

                return '[tarjado: '.$rotulo.']';
            }, $texto);
            if ($resultado === null) {
                // Falha fechada: sem tarja garantida, não há versão pública.
                throw new RegraArquivistica('A tarja automática falhou ('.preg_last_error_msg().'). A versão pública não foi gerada.');
            }
            $texto = $resultado;
        }

        return ['texto' => $texto, 'ocorrencias' => $ocorrencias];
    }

    public static function cpfValido(string $cpf): bool
    {
        $d = preg_replace('/\D/', '', $cpf) ?? '';
        if (strlen($d) !== 11 || preg_match('/^(\d)\1{10}$/', $d)) {
            return false;
        }
        for ($t = 9; $t < 11; $t++) {
            $soma = 0;
            for ($i = 0; $i < $t; $i++) {
                $soma += (int) $d[$i] * (($t + 1) - $i);
            }
            if ((int) $d[$t] !== ((10 * $soma) % 11) % 10) {
                return false;
            }
        }

        return true;
    }

    public function gerarVersao(Volume $volume, User $usuario, ?PedidoLai $pedido = null): VersaoTarjada
    {
        $dossie = $volume->dossie;
        if (! $volume->certificado()) {
            throw new RegraArquivistica('Só volume certificado gera versão para a LAI.');
        }
        if ($dossie->sigilo === 'sigiloso') {
            throw new RegraArquivistica('Processo sigiloso não tem versão pública. Responda o pedido pela negativa fundamentada (LAI, art. 24).');
        }
        $partes = [];
        $ocorrencias = [];
        foreach ($volume->paginas()->whereNotNull('ordem_no_pdf')->get(['numero_folha', 'lado', 'texto_ocr']) as $p) {
            $r = $this->tarjar((string) $p->texto_ocr, (bool) $dossie->contem_dado_saude);
            $rotulo = 'fl. '.$p->numero_folha.($p->lado === 'verso' ? ' v.' : '');
            $partes[] = '['.$rotulo.']'."\n".$r['texto'];
            foreach ($r['ocorrencias'] as $tipo => $n) {
                $ocorrencias[] = ['tipo' => $tipo, 'folha' => $p->numero_folha, 'lado' => $p->lado, 'quantidade' => $n];
            }
        }
        $texto = implode("\n\n", $partes);
        $versao = VersaoTarjada::query()->create([
            'volume_id' => $volume->id, 'pedido_lai_id' => $pedido?->id, 'ocorrencias' => $ocorrencias,
            'texto_tarjado' => $texto, 'hash_texto' => hash('sha256', $texto), 'gerado_por' => $usuario->id,
        ]);
        Auditoria::registrar($usuario->id, 'lai.tarja', 'volume:'.$volume->id, [
            'versao' => $versao->id, 'pedido' => $pedido?->protocolo, 'ocorrencias' => array_sum(array_column($ocorrencias, 'quantidade')),
        ]);

        return $versao;
    }

    /** Publica no portal depois da revisão humana. */
    public function publicar(VersaoTarjada $versao, User $revisor): VersaoTarjada
    {
        if ($versao->publicada) {
            throw new RegraArquivistica('Esta versão já está publicada.');
        }
        $dossie = $versao->volume->dossie;
        if ($dossie->sigilo !== 'publico' || $dossie->contem_dado_saude) {
            throw new RegraArquivistica('Só processo público e sem dado de saúde vai ao portal. Para restrito, entregue a versão tarjada ao solicitante.');
        }
        $versao->update(['publicada' => true, 'revisado_por' => $revisor->id]);
        Auditoria::registrar($revisor->id, 'lai.publicada', 'volume:'.$versao->volume_id, ['versao' => $versao->id, 'hash_texto' => $versao->hash_texto]);

        return $versao;
    }

    /** Tira do portal sem apagar: a versão continua guardada e a retirada fica na auditoria. */
    public function despublicar(VersaoTarjada $versao, User $usuario, string $motivo): VersaoTarjada
    {
        if (! $versao->publicada) {
            throw new RegraArquivistica('Esta versão não está publicada.');
        }
        if (mb_strlen(trim($motivo)) < 10) {
            throw new RegraArquivistica('Informe o motivo da retirada com pelo menos 10 caracteres.');
        }
        $versao->update(['publicada' => false]);
        Auditoria::registrar($usuario->id, 'lai.despublicada', 'volume:'.$versao->volume_id, ['versao' => $versao->id, 'motivo' => trim($motivo)]);

        return $versao;
    }
}
