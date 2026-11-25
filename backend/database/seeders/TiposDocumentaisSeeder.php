<?php

namespace Database\Seeders;

use App\Models\TipoDocumental;
use Illuminate\Database\Seeder;

/**
 * Tipos documentais do protótipo. Colunas: código, nome, cor, classificação,
 * nível de acesso padrão, dados pessoais, temporalidade e destinação final.
 */
class TiposDocumentaisSeeder extends Seeder
{
    public const TIPOS = [
        ['CT', 'Contrato', '#005EC7', '030.2 Contratos e convênios', 'restrito', false, 'Vigência + 10 anos', 'Eliminação'],
        ['NE', 'Nota de empenho', '#0A6672', '050.2 Execução da despesa', 'restrito', false, '10 anos após aprovação das contas', 'Eliminação'],
        ['PO', 'Portaria', '#3B4BA8', '020.1 Atos de pessoal', 'publico', false, 'Permanente', 'Guarda permanente'],
        ['DE', 'Decreto', '#2C3F86', '010.2 Atos normativos', 'publico', false, 'Permanente', 'Guarda permanente'],
        ['FP', 'Folha de pagamento', '#16683F', '020.4 Folha de pagamento', 'restrito', true, '5 anos + 47 anos', 'Eliminação'],
        ['AL', 'Alvará de construção', '#8A4B00', '040.3 Licenciamento de obras', 'publico', false, 'Permanente', 'Guarda permanente'],
        ['MA', 'Ficha de matrícula', '#9C3F1E', '070.2 Vida escolar', 'restrito', true, 'Permanente', 'Guarda permanente'],
        ['PR', 'Prontuário funcional', '#B0261E', '020.6 Saúde do servidor', 'sigiloso', true, '100 anos', 'Guarda permanente'],
        ['AT', 'Ata de conselho', '#4B5A78', '010.4 Colegiados', 'publico', false, 'Permanente', 'Guarda permanente'],
        ['CB', 'Cadastro de benefício', '#4F6B1F', '060.3 Benefícios eventuais', 'restrito', true, '5 anos', 'Eliminação'],
        ['PJ', 'Parecer jurídico', '#7A3B5C', '010.6 Assessoria jurídica', 'restrito', false, 'Permanente', 'Guarda permanente'],
        ['RA', 'Relatório de auditoria interna', '#2F5D50', '050.6 Controle interno', 'restrito', false, 'Permanente', 'Guarda permanente'],
        ['LA', 'Licença ambiental', '#3E6B1F', '040.5 Licenciamento ambiental', 'publico', false, 'Vigência + 5 anos', 'Eliminação'],
        ['CP', 'Cadastro de produtor rural', '#6B5A1E', '080.2 Fomento agropecuário', 'restrito', true, '5 anos', 'Eliminação'],
    ];

    public function run(): void
    {
        foreach (self::TIPOS as [$codigo, $nome, $cor, $classificacao, $nivel, $pii, $temporalidade, $destinacao]) {
            TipoDocumental::query()->updateOrCreate(
                ['codigo' => $codigo],
                [
                    'nome' => $nome,
                    'cor' => $cor,
                    'classificacao' => $classificacao,
                    'nivel_acesso_padrao' => $nivel,
                    'contem_dados_pessoais' => $pii,
                    'temporalidade' => $temporalidade,
                    'destinacao' => $destinacao,
                ]
            );
        }
    }
}
