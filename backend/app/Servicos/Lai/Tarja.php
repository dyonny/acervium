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
        'E-mail' => '/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/',
        'Cartão SUS' => '/\b[1-2789]\d{2}\s\d{4}\s\d{4}\s\d{4}\b/',
        'CPF' => '/\b\d{3}\.\d{3}\.\d{3}-\d{2}\b|\b\d{11}\b/',
        'RG' => '/\bRG\b[\s:nº°.]*[\dXx.\-]{5,14}/iu',
        'Telefone' => '/\(\d{2}\)\s?9?\d{4}-?\d{4}\b|\b\d{2}\s9\d{4}-\d{4}\b|\b9?\d{4}-\d{4}\b/',
        'CID' => '/\bCID(?:-?10)?[\s:]*[A-TV-Z]\d{2}(?:\.\d)?\b/iu',
    ];

    /**
     * @return array{texto: string, ocorrencias: array<string, int>}
     */
    public function tarjar(string $texto): array
    {
        $ocorrencias = [];
        foreach (self::PADROES as $tipo => $padrao) {
            $texto = preg_replace_callback($padrao, function (array $m) use ($tipo, &$ocorrencias) {
                if ($tipo === 'CPF' && ! str_contains($m[0], '.') && ! self::cpfValido($m[0])) {
                    return $m[0]; // 11 dígitos soltos só são CPF se o dígito verificador conferir
                }
                $ocorrencias[$tipo] = ($ocorrencias[$tipo] ?? 0) + 1;

                return '[tarjado: '.$tipo.']';
            }, $texto) ?? $texto;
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
            $r = $this->tarjar((string) $p->texto_ocr);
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
        if ($versao->volume->dossie->sigilo === 'sigiloso') {
            throw new RegraArquivistica('Processo sigiloso não vai ao portal.');
        }
        $versao->update(['publicada' => true, 'revisado_por' => $revisor->id]);
        Auditoria::registrar($revisor->id, 'lai.publicada', 'volume:'.$versao->volume_id, ['versao' => $versao->id, 'hash_texto' => $versao->hash_texto]);

        return $versao;
    }
}
