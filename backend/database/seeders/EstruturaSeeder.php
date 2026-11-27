<?php

namespace Database\Seeders;

use App\Models\Fundo;
use App\Models\Orgao;
use App\Models\Serie;
use App\Models\Caixa;
use App\Models\TipoDocumental;
use Illuminate\Database\Seeder;

/**
 * Fundos (secretarias), séries (fundo × tipo) e caixas. Fundos e tipos seguem o protótipo.
 */
class EstruturaSeeder extends Seeder
{
    /** [nome, sigla, nome curto] na mesma ordem do protótipo. Os índices de TIPOS apontam para cá. */
    public const FUNDOS = [
        ['Gabinete do Prefeito', 'GAB', 'Gabinete do Prefeito'],
        ['Procuradoria-Geral do Município', 'PGM', 'Procuradoria-Geral'],
        ['Controladoria-Geral do Município', 'CGM', 'Controladoria-Geral'],
        ['Secretaria Municipal de Administração', 'SEMAD', 'Administração'],
        ['Secretaria Municipal de Finanças e Tributação', 'SEFIN', 'Finanças e Tributação'],
        ['Secretaria Municipal de Educação, Ciência e Tecnologia', 'SEMECT', 'Educação, Ciência e Tecnologia'],
        ['Secretaria Municipal de Saúde', 'SEMUS', 'Saúde'],
        ['Secretaria Municipal de Assistência Social', 'SEMAS', 'Assistência Social'],
        ['Secretaria Municipal de Infraestrutura e Obras', 'SEINFRA', 'Infraestrutura e Obras'],
        ['Secretaria Municipal de Agricultura', 'SEMAGRI', 'Agricultura'],
        ['Secretaria Municipal de Meio Ambiente', 'SEMMA', 'Meio Ambiente'],
        ['Secretaria Municipal de Cultura, Turismo e Esporte', 'SECTUR', 'Cultura, Turismo e Esporte'],
    ];

    /** Fundos (índices em FUNDOS) que produzem cada tipo, como no protótipo. */
    public const SECRETARIAS_POR_TIPO = [
        'CT' => [4, 8, 5, 6, 11], 'NE' => [4], 'PO' => [3, 0], 'DE' => [0], 'FP' => [3, 4],
        'AL' => [8], 'MA' => [5], 'PR' => [6, 3], 'AT' => [7, 6, 5, 9, 10, 11], 'CB' => [7],
        'PJ' => [1], 'RA' => [2], 'LA' => [10], 'CP' => [9],
    ];

    public const CAIXAS_POR_SERIE = 3;

    public function run(): void
    {
        $orgao = Orgao::query()->where('sigla', 'ROS')->firstOrFail();

        foreach (self::FUNDOS as [$nome, $sigla, $curto]) {
            Fundo::query()->updateOrCreate(
                ['orgao_id' => $orgao->id, 'sigla' => $sigla],
                ['nome' => $nome, 'nome_curto' => $curto]
            );
        }

        $fundos = Fundo::query()->where('orgao_id', $orgao->id)->get()->keyBy('sigla');
        $tipos = TipoDocumental::query()->get()->keyBy('codigo');

        foreach (self::SECRETARIAS_POR_TIPO as $codigoTipo => $indicesFundos) {
            foreach ($indicesFundos as $indice) {
                $fundo = $fundos[self::FUNDOS[$indice][1]];
                $tipo = $tipos[$codigoTipo];

                $serie = Serie::query()->updateOrCreate(
                    ['fundo_id' => $fundo->id, 'tipo_documental_id' => $tipo->id],
                    ['codigo_classe' => $tipo->classificacao]
                );

                for ($n = 1; $n <= self::CAIXAS_POR_SERIE; $n++) {
                    Caixa::query()->updateOrCreate(
                        ['codigo' => sprintf('%s-%s-%03d', $fundo->sigla, $codigoTipo, $n)],
                        [
                            'serie_id' => $serie->id,
                            'orgao_id' => $orgao->id,
                            'fundo_id' => $fundo->id,
                            'deposito' => $n === 1 ? 'Depósito Central' : 'Depósito Anexo',
                            'estante' => 'E'.(($n - 1) % 4 + 1),
                            'prateleira' => 'P'.$n,
                        ]
                    );
                }
            }
        }
    }
}
