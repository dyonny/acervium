<?php

namespace App\Servicos\Assinatura;

/**
 * Monta a versão assinada de um volume, num arquivo novo: as páginas do PDF original com um carimbo de assinatura
 * no rodapé e a folha de assinaturas no fim (desenho, nome, papel, data, código e o QR da verificação).
 * O arquivo de entrada não é alterado. Caminhos absolutos no disco do servidor.
 */
interface GeradorPdfAssinado
{
    /**
     * @param  array{documento: string, titulo: string, orgao: string, hash_base: string, url_verificacao: string,
     *               assinaturas: list<array{nome: string, papel: string, quando: string, codigo: string, imagem: string}>}  $dados
     * @return array{paginas: int, paginas_folha: int} total de páginas do PDF gerado e quantas são da folha de assinaturas
     */
    public function gerar(string $entrada, string $saida, array $dados): array;
}
