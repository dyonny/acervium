<?php

namespace Database\Seeders;

use App\Models\Dossie;
use App\Models\DossieRelacao;
use App\Models\Orgao;
use App\Models\PedidoLai;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Dados FICTÍCIOS das seções 12 e 13: relações dos processos (fornecedor, servidor, imóvel) e pedidos LAI.
 * CNPJ, matrícula e inscrição são inventados e não pertencem a ninguém.
 */
class GestaoSeeder extends Seeder
{
    /** [dossiê, tipo, identificador, nome] */
    public const RELACOES = [
        ['PA-0123-2014', 'fornecedor', '00.111.222/0001-00', 'Construtora Fictícia Norte Ltda.'],
        ['PA-0310-2017', 'fornecedor', '00.333.444/0001-00', 'Distribuidora Fictícia de Alimentos Ltda.'],
        ['PA-0458-2019', 'imovel', '01.02.0345.0001', 'Imóvel fictício da Rua das Palmeiras'],
        ['PA-0077-2012', 'servidor', '0000', 'Servidor fictício, matrícula 0000'],
        ['PA-0512-2020', 'fornecedor', '00.111.222/0001-00', 'Construtora Fictícia Norte Ltda.'],
    ];

    public function run(): void
    {
        $orgao = Orgao::query()->where('sigla', 'ROS')->firstOrFail();

        foreach (self::RELACOES as [$codigo, $tipo, $identificador, $nome]) {
            $dossie = Dossie::query()->where('orgao_id', $orgao->id)->where('codigo', $codigo)->first();
            if ($dossie) {
                DossieRelacao::query()->updateOrCreate(
                    ['dossie_id' => $dossie->id, 'tipo' => $tipo, 'identificador' => DossieRelacao::normalizar($identificador)],
                    ['nome' => $nome]
                );
            }
        }

        $hoje = Carbon::today();
        $pedidos = [
            ['LAI-DEMO-0001', 'Cidadã fictícia Maria Exemplo', 'Cópia do contrato de merenda escolar de 2017.', $hoje->copy()->subDays(17), 'aberto'],
            ['LAI-DEMO-0002', 'Associação fictícia de moradores', 'Alvará de construção da Rua das Palmeiras.', $hoje->copy()->subDays(40), 'respondido'],
        ];
        foreach ($pedidos as [$protocolo, $solicitante, $descricao, $recebido, $situacao]) {
            PedidoLai::query()->updateOrCreate(['orgao_id' => $orgao->id, 'protocolo' => $protocolo], [
                'solicitante' => $solicitante, 'descricao' => $descricao, 'recebido_em' => $recebido,
                'prazo_em' => $recebido->copy()->addDays(PedidoLai::PRAZO_DIAS), 'situacao' => $situacao,
                'resposta' => $situacao === 'respondido' ? 'Documento disponibilizado no portal da transparência.' : null,
                'respondido_em' => $situacao === 'respondido' ? $recebido->copy()->addDays(12) : null,
            ]);
        }
    }
}
