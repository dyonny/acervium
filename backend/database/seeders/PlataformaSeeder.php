<?php

namespace Database\Seeders;

use App\Models\ConfiguracaoOrgao;
use App\Models\ContatoCliente;
use App\Models\Contrato;
use App\Models\EtapaImplantacao;
use App\Models\LocalArmazenamento;
use App\Models\Orgao;
use App\Models\Plano;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Planos da plataforma e dados FICTÍCIOS de demonstração: contrato, contatos, implantação e locais de
 * armazenamento da Prefeitura de Rosário (demonstração) e uma Câmara fictícia em implantação.
 * Valores, nomes, e-mails e números de contrato são inventados.
 */
class PlataformaSeeder extends Seeder
{
    /** [código, nome, descrição, módulos, páginas/mês, GB, usuários, estações, SLA %, atendimento em horas] */
    public const PLANOS = [
        ['essencial', 'Essencial', 'Acervo, OCR e pedidos LAI', ['portal_lai'], 20000, 200, 15, 1, 99.0, 48],
        ['profissional', 'Profissional', 'Essencial + estação sem internet, leitura de caixa pelo celular e exportação', ['portal_lai', 'estacao', 'campo', 'exportacao'], 60000, 1000, 40, 3, 99.5, 24],
        ['completo', 'Completo', 'Profissional + módulos de IA e atendimento prioritário', ['portal_lai', 'estacao', 'campo', 'exportacao', 'ocr_ia', 'classificacao_ia', 'assistente'], 150000, 3000, 100, 8, 99.8, 8],
    ];

    public function run(): void
    {
        foreach (self::PLANOS as [$codigo, $nome, $descricao, $modulos, $paginas, $gb, $usuarios, $estacoes, $sla, $horas]) {
            Plano::query()->updateOrCreate(['codigo' => $codigo], [
                'nome' => $nome, 'descricao' => $descricao, 'modulos' => $modulos, 'franquia_paginas_mes' => $paginas, 'armazenamento_gb' => $gb,
                'usuarios' => $usuarios, 'estacoes' => $estacoes, 'sla_disponibilidade' => $sla, 'sla_atendimento_horas' => $horas, 'ativo' => true,
            ]);
        }
        $planos = Plano::query()->get()->keyBy('codigo');
        $hoje = Carbon::today();

        $ros = Orgao::query()->where('sigla', 'ROS')->first();
        if ($ros) {
            $ros->update(['nome_curto' => 'Rosário', 'tipo' => 'prefeitura', 'municipio' => 'Rosário', 'situacao' => 'ativo',
                'caixas_estimadas' => 1200, 'metros_lineares' => 180, 'paginas_estimadas' => 2400000]);
            Contrato::query()->updateOrCreate(['orgao_id' => $ros->id, 'numero' => 'DEMO-012/2026'], [
                'plano_id' => $planos['completo']->id, 'processo_licitatorio' => 'DEMO-PL-0045/2026', 'modalidade' => 'Pregão eletrônico',
                'inicio' => $hoje->copy()->subMonths(4)->startOfMonth(), 'fim' => $hoje->copy()->addMonths(8)->endOfMonth(),
                'forma_cobranca' => 'mista', 'valor_mensal' => 18500.00, 'valor_pagina' => 0.0850, 'situacao' => 'vigente',
                'observacoes' => 'Contrato fictício de demonstração.',
            ]);
            $this->contatos($ros, 'rosario');
            $this->etapas($ros, $hoje->copy()->subMonths(4), concluidas: 8);
            foreach ([['principal', 'Nuvem com bloqueio contra exclusão (demonstração)', 'São Paulo (sa-east-1)', 'acervium-demo-ros', true, 3000],
                ['replica', 'Nuvem, segunda região (demonstração)', 'Rio de Janeiro', 'acervium-demo-ros-replica', true, 3000],
                ['fria', 'Fita LTO fora de linha (demonstração)', 'Cofre em São Luís', null, false, 6000]] as [$papel, $prov, $reg, $end, $lock, $cap]) {
                LocalArmazenamento::query()->updateOrCreate(['orgao_id' => $ros->id, 'papel' => $papel], [
                    'provedor' => $prov, 'regiao' => $reg, 'endereco' => $end, 'bloqueio_exclusao' => $lock, 'capacidade_gb' => $cap, 'situacao' => 'ok',
                    'ultimo_backup_em' => $hoje->copy()->subDay(), 'ultimo_teste_restauracao_em' => $hoje->copy()->subDays(40),
                ]);
            }
        }

        $camara = Orgao::query()->updateOrCreate(['sigla' => 'CMROS'], [
            'nome' => 'Câmara Municipal de Rosário – MA', 'nome_curto' => 'Câmara de Rosário', 'uf' => 'MA', 'tipo' => 'camara', 'municipio' => 'Rosário',
            'demonstracao' => true, 'situacao' => 'implantacao', 'caixas_estimadas' => 150, 'metros_lineares' => 22, 'paginas_estimadas' => 300000,
        ]);
        ConfiguracaoOrgao::paraOrgao($camara);
        Contrato::query()->updateOrCreate(['orgao_id' => $camara->id, 'numero' => 'DEMO-003/2026'], [
            'plano_id' => $planos['essencial']->id, 'modalidade' => 'Dispensa de licitação', 'inicio' => $hoje->copy()->subWeeks(3),
            'fim' => $hoje->copy()->addMonths(2), 'forma_cobranca' => 'pagina', 'valor_pagina' => 0.1200, 'situacao' => 'vigente',
            'observacoes' => 'Contrato fictício de demonstração.',
        ]);
        $this->contatos($camara, 'camara');
        $this->etapas($camara, $hoje->copy()->subWeeks(3), concluidas: 2);
    }

    private function contatos(Orgao $orgao, string $base): void
    {
        foreach (ContatoCliente::PAPEIS as $papel => $rotulo) {
            ContatoCliente::query()->updateOrCreate(['orgao_id' => $orgao->id, 'papel' => $papel], [
                'nome' => $rotulo.' (fictício)', 'email' => str_replace('_', '-', $papel).'.'.$base.'@teste.exemplo.gov.br', 'telefone' => '(98) 0000-0000',
            ]);
        }
    }

    private function etapas(Orgao $orgao, Carbon $inicio, int $concluidas): void
    {
        $ordem = 0;
        foreach (EtapaImplantacao::PADRAO as $codigo => $nome) {
            $ordem++;
            $previsto = $inicio->copy()->addWeeks($ordem * 2);
            EtapaImplantacao::query()->updateOrCreate(['orgao_id' => $orgao->id, 'codigo' => $codigo], [
                'ordem' => $ordem, 'nome' => $nome, 'previsto_em' => $previsto,
                'realizado_em' => $ordem <= $concluidas ? $previsto : null, 'responsavel' => $ordem <= $concluidas ? 'Equipe de implantação' : null,
            ]);
        }
    }
}
