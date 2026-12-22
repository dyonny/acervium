<?php

namespace App\Servicos\Assinatura;

/**
 * Monta a versão assinada de um volume: o PDF original, sem alteração, com a folha de assinaturas no fim
 * (desenho, nome, papel, data, código e o QR da verificação). Caminhos absolutos no disco do servidor.
 */
interface GeradorPdfAssinado
{
    /**
     * @param  array{documento: string, titulo: string, orgao: string, hash_base: string, url_verificacao: string,
     *               assinaturas: list<array{nome: string, papel: string, quando: string, codigo: string, imagem: string}>}  $dados
     */
    public function gerar(string $entrada, string $saida, array $dados): void;
}
