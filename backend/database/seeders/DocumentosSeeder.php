<?php

namespace Database\Seeders;

use App\Models\Caixa;
use App\Models\Serie;
use App\Models\TipoDocumental;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Gera os documentos fictícios de demonstração (12.480, como no protótipo).
 * A semente é fixa: rodar de novo produz exatamente o mesmo acervo.
 * Nenhum dado real entra aqui. Títulos, números e códigos são inventados.
 */
class DocumentosSeeder extends Seeder
{
    public const TOTAL = 12480;
    public const SEMENTE = 20261124;

    private const ALFABETO = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
    private const TAMANHO_LOTE = 500;

    private const OBJETOS = [
        'manutenção de vias', 'coleta de resíduos', 'merenda escolar', 'transporte escolar',
        'iluminação pública', 'medicamentos da atenção básica', 'combustível da frota',
        'material de expediente', 'obras de drenagem', 'serviços de limpeza', 'consultoria técnica',
    ];

    public function run(): void
    {
        mt_srand(self::SEMENTE);

        $tipos = TipoDocumental::query()->get()->keyBy('codigo');
        $series = Serie::query()->with(['fundo', 'caixas'])->get();
        $seriesPorTipo = $series->groupBy('tipo_documental_id');
        $orgaoId = $series->first()->fundo->orgao_id;

        $pesos = [
            'CT' => 9, 'NE' => 22, 'PO' => 10, 'DE' => 5, 'FP' => 8, 'AL' => 8, 'MA' => 14,
            'PR' => 6, 'AT' => 6, 'CB' => 12, 'PJ' => 5, 'RA' => 3, 'LA' => 4, 'CP' => 4,
        ];
        $pesoTotal = array_sum($pesos);

        $codigosUsados = [];
        $lote = [];
        $agora = Carbon::now()->startOfSecond();

        for ($i = 0; $i < self::TOTAL; $i++) {
            $codigoTipo = $this->sortearTipo($pesos, $pesoTotal);
            $tipo = $tipos[$codigoTipo];
            $serieDoTipo = $seriesPorTipo[$tipo->id]->random();
            $caixa = $serieDoTipo->caixas->random();

            $ano = mt_rand(2005, 2026);
            $numero = mt_rand(1, 999);
            $titulo = $this->titulo($codigoTipo, $numero, $ano);
            $situacao = $this->sortearSituacao();

            $codigo = $this->codigoUnico($codigosUsados);

            $lote[] = [
                'orgao_id' => $orgaoId,
                'fundo_id' => $serieDoTipo->fundo_id,
                'serie_id' => $serieDoTipo->id,
                'caixa_id' => $caixa->id,
                'tipo_documental_id' => $tipo->id,
                'codigo' => $codigo,
                'titulo' => $titulo,
                'ano' => $ano,
                'paginas' => mt_rand(1, 480),
                'nivel_acesso' => $tipo->nivel_acesso_padrao,
                'contem_dados_pessoais' => $tipo->contem_dados_pessoais,
                'situacao' => $situacao,
                'hash_sha256' => $situacao === 'certificado' ? hash('sha256', $codigo.'|'.$titulo) : null,
                'created_at' => $agora,
                'updated_at' => $agora,
            ];

            if (count($lote) === self::TAMANHO_LOTE) {
                DB::table('documentos')->insert($lote);
                $lote = [];
            }
        }

        if ($lote !== []) {
            DB::table('documentos')->insert($lote);
        }
    }

    /** @param array<string, int> $pesos */
    private function sortearTipo(array $pesos, int $pesoTotal): string
    {
        $sorteio = mt_rand(1, $pesoTotal);
        foreach ($pesos as $codigo => $peso) {
            $sorteio -= $peso;
            if ($sorteio <= 0) {
                return $codigo;
            }
        }

        return array_key_last($pesos);
    }

    private function sortearSituacao(): string
    {
        $r = mt_rand(1, 100);

        return $r <= 85 ? 'certificado' : ($r <= 95 ? 'conferido' : 'capturado');
    }

    /** @param array<string, true> $usados */
    private function codigoUnico(array &$usados): string
    {
        do {
            $codigo = 'ROS-';
            for ($p = 0; $p < 2; $p++) {
                for ($c = 0; $c < 4; $c++) {
                    $codigo .= self::ALFABETO[mt_rand(0, strlen(self::ALFABETO) - 1)];
                }
                $codigo .= $p === 0 ? '-' : '';
            }
        } while (isset($usados[$codigo]));

        $usados[$codigo] = true;

        return $codigo;
    }

    private function titulo(string $codigoTipo, int $numero, int $ano): string
    {
        $objeto = self::OBJETOS[mt_rand(0, count(self::OBJETOS) - 1)];

        return match ($codigoTipo) {
            'CT' => "Contrato nº {$numero}/{$ano} — {$objeto}",
            'NE' => sprintf('Nota de empenho nº %d/%04d — %s', $ano, $numero, $objeto),
            'PO' => "Portaria nº {$numero}/{$ano} — {$objeto}",
            'DE' => sprintf('Decreto nº %03d/%d — %s', $numero, $ano, $objeto),
            'FP' => 'Folha de pagamento — '.Carbon::create($ano, mt_rand(1, 12))->translatedFormat('F/Y'),
            'AL' => "Alvará de construção nº {$numero}/{$ano} — {$objeto}",
            'MA' => "Fichas de matrícula {$ano} — turma ".(($numero % 9) + 1),
            'PR' => "Prontuário funcional de servidor nº {$numero} ({$ano})",
            'AT' => "Ata da ".(($numero % 12) + 1)."ª reunião do conselho municipal — {$ano}",
            'CB' => "Cadastro de benefício eventual nº {$numero}/{$ano}",
            'PJ' => "Parecer jurídico nº {$numero}/{$ano} — {$objeto}",
            'RA' => "Relatório de auditoria interna nº ".(($numero % 40) + 1)."/{$ano} — {$objeto}",
            'LA' => "Licença ambiental nº {$numero}/{$ano} — {$objeto}",
            'CP' => "Cadastro de produtor rural nº {$numero}/{$ano}",
            default => "Documento {$numero}/{$ano}",
        };
    }
}
