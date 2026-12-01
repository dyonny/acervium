<?php

namespace Database\Seeders;

use App\Models\Classe;
use App\Models\ConfiguracaoOrgao;
use App\Models\Orgao;
use App\Models\TipoDocumental;
use Illuminate\Database\Seeder;

/**
 * Plano de classificação e tabela de temporalidade de DEMONSTRAÇÃO (especificação, seção 3.4).
 * Classes de atividades-meio ficam como modelo base (orgao_id nulo); as de atividades-fim ficam no órgão.
 * Os códigos e prazos espelham o protótipo e são ilustrativos: na implantação carrega-se a tabela
 * oficial do CONARQ para as atividades-meio, e a CPAD do município ajusta as atividades-fim.
 * Também liga cada tipo documental à sua classe e cria a configuração padrão do órgão (híbrido).
 */
class ClassesSeeder extends Seeder
{
    /** [código, nome, pai, corrente, intermediário, evento, descrição do prazo, destinação, valor histórico, meio?] */
    public const CLASSES = [
        ['010', 'Organização e funcionamento', null, null, null, null, null, 'guarda_permanente', true, true],
        ['010.2', 'Atos normativos', '010', null, null, null, 'Permanente', 'guarda_permanente', true, true],
        ['010.4', 'Colegiados', '010', null, null, null, 'Permanente', 'guarda_permanente', true, true],
        ['010.6', 'Assessoria jurídica', '010', null, null, null, 'Permanente', 'guarda_permanente', false, true],
        ['020', 'Pessoal', null, null, null, null, null, 'guarda_permanente', false, true],
        ['020.1', 'Atos de pessoal', '020', null, null, null, 'Permanente', 'guarda_permanente', false, true],
        ['020.4', 'Folha de pagamento', '020', 5, 47, null, '5 anos + 47 anos', 'eliminacao', false, true],
        ['020.6', 'Saúde do servidor', '020', 100, 0, null, '100 anos', 'guarda_permanente', false, true],
        ['030', 'Material e contratações', null, null, null, null, null, 'eliminacao', false, true],
        ['030.2', 'Contratos e convênios', '030', 10, 0, 'fim da vigência do contrato', 'Vigência + 10 anos', 'eliminacao', false, true],
        ['050', 'Orçamento e finanças', null, null, null, null, null, 'eliminacao', false, true],
        ['050.2', 'Execução da despesa', '050', 10, 0, 'aprovação das contas pelo TCE', '10 anos após aprovação das contas', 'eliminacao', false, true],
        ['050.6', 'Controle interno', '050', null, null, null, 'Permanente', 'guarda_permanente', false, true],
        ['040', 'Obras, urbanismo e meio ambiente', null, null, null, null, null, 'guarda_permanente', false, false],
        ['040.3', 'Licenciamento de obras', '040', null, null, null, 'Permanente', 'guarda_permanente', false, false],
        ['040.5', 'Licenciamento ambiental', '040', 5, 0, 'fim da vigência da licença', 'Vigência + 5 anos', 'eliminacao', false, false],
        ['060', 'Assistência social', null, null, null, null, null, 'eliminacao', false, false],
        ['060.3', 'Benefícios eventuais', '060', 5, 0, null, '5 anos', 'eliminacao', false, false],
        ['070', 'Educação', null, null, null, null, null, 'guarda_permanente', false, false],
        ['070.2', 'Vida escolar', '070', null, null, null, 'Permanente', 'guarda_permanente', false, false],
        ['080', 'Agricultura', null, null, null, null, null, 'eliminacao', false, false],
        ['080.2', 'Fomento agropecuário', '080', 5, 0, null, '5 anos', 'eliminacao', false, false],
    ];

    /** Tipo documental → perfil do Anexo I. */
    public const PERFIS = ['MA' => 'man-pb', 'AT' => 'man-pb', 'AL' => 'txt-pb'];

    /** Campos obrigatórios por tipo (seção 3.5). */
    public const CAMPOS = [
        'CT' => ['fornecedor', 'valor', 'numero'],
        'PO' => ['servidor', 'numero'],
        'NE' => ['credor', 'valor', 'numero'],
        'DE' => ['numero'],
        'AL' => ['endereco', 'requerente'],
    ];

    public function run(): void
    {
        $orgao = Orgao::query()->where('sigla', 'ROS')->firstOrFail();
        $orgao->update(['tipo' => 'prefeitura', 'municipio' => 'Rosário', 'cnpj' => '00.000.000/0001-00']);

        $ids = [];
        foreach (self::CLASSES as [$codigo, $nome, $pai, $corrente, $inter, $evento, $descricao, $destinacao, $historico, $meio]) {
            $orgaoId = $meio ? null : $orgao->id;
            $classe = Classe::query()->updateOrCreate(
                ['orgao_id' => $orgaoId, 'codigo' => $codigo],
                [
                    'nome' => $nome,
                    'pai_id' => $pai ? $ids[$pai] : null,
                    'prazo_corrente_anos' => $corrente,
                    'prazo_intermediario_anos' => $inter,
                    'evento_contagem' => $evento,
                    'prazo_descricao' => $descricao,
                    'destinacao' => $destinacao,
                    'valor_historico' => $historico,
                ]
            );
            $ids[$codigo] = $classe->id;
        }

        foreach (TipoDocumental::query()->get() as $tipo) {
            $codigo = strtok((string) $tipo->classificacao, ' ');
            $tipo->update([
                'classe_id' => $ids[$codigo] ?? null,
                'perfil_digitalizacao' => self::PERFIS[$tipo->codigo] ?? 'txt-pb',
                'campos_obrigatorios' => self::CAMPOS[$tipo->codigo] ?? [],
            ]);
        }

        ConfiguracaoOrgao::paraOrgao($orgao);
    }
}
