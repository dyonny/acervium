<?php

namespace App\Servicos\Captura;

use App\Exceptions\RegraArquivistica;
use App\Models\Auditoria;
use App\Models\Pagina;
use App\Models\User;
use App\Models\Volume;
use Illuminate\Support\Facades\DB;

/**
 * Controle automático de imagem ANTES da conferência (especificação, seção 7, passo 5; seção 13, item 2).
 * O worker mede cada página (resolução, inclinação, fração de tinta, tamanho) e este serviço aplica os
 * padrões mínimos do Decreto 10.278, Anexo I, por perfil de digitalização:
 *
 * - resolução abaixo do mínimo do perfil (300 dpi; 600 dpi para plantas e mapas): REPROVADA, reescanear;
 * - inclinação acima de 5°: REPROVADA; entre 2° e 5°: ALERTA (a conferência olha);
 * - página quase sem tinta que não foi registrada como verso em branco: ALERTA (pode ser folha esquecida);
 * - imagem cortada (lado menor que 90% do esperado para A4 na resolução medida): ALERTA.
 *
 * Volume com página reprovada não segue para a conferência. A decisão fica gravada na página e na auditoria.
 */
class ControleImagem
{
    /** Resolução mínima por perfil (Anexo I). */
    public const DPI_MINIMO = [
        'txt-pb' => 300, 'txt-pb-il' => 300, 'txt-cor' => 300, 'man-pb' => 300, 'man-cor' => 300, 'foto' => 300, 'planta' => 600,
    ];

    public const INCLINACAO_ALERTA = 2.0;

    public const INCLINACAO_REPROVA = 5.0;

    /** Fração de pixels escuros abaixo da qual a página é considerada em branco. */
    public const TINTA_MINIMA = 0.002;

    /** Lado menor de uma folha A4 em polegadas (210 mm). */
    private const A4_LADO_MENOR_POL = 8.27;

    /**
     * @param  array{dpi?: int|null, inclinacao?: float|null, tinta?: float|null, largura_px?: int|null, altura_px?: int|null}  $medidas
     * @return array{situacao: string, motivos: list<string>}
     */
    public function avaliar(array $medidas, string $perfil): array
    {
        $minimo = self::DPI_MINIMO[$perfil] ?? 300;
        $reprova = [];
        $alerta = [];

        $dpi = $medidas['dpi'] ?? null;
        if ($dpi === null) {
            $alerta[] = 'Resolução não informada pelo scanner.';
        } elseif ($dpi < $minimo) {
            $reprova[] = "Resolução de {$dpi} dpi, abaixo do mínimo de {$minimo} dpi do Decreto 10.278, Anexo I.";
        }

        $inclinacao = abs((float) ($medidas['inclinacao'] ?? 0));
        if ($inclinacao > self::INCLINACAO_REPROVA) {
            $reprova[] = sprintf('Inclinação de %.1f°, acima de %.0f°.', $inclinacao, self::INCLINACAO_REPROVA);
        } elseif ($inclinacao > self::INCLINACAO_ALERTA) {
            $alerta[] = sprintf('Inclinação de %.1f°.', $inclinacao);
        }

        if (isset($medidas['tinta']) && $medidas['tinta'] < self::TINTA_MINIMA) {
            $alerta[] = 'Página quase em branco: confira se é verso em branco ou folha esquecida.';
        }

        if ($dpi && isset($medidas['largura_px'], $medidas['altura_px'])) {
            $menorLado = min($medidas['largura_px'], $medidas['altura_px']) / $dpi;
            if ($menorLado < self::A4_LADO_MENOR_POL * 0.9 && $perfil !== 'foto') {
                $alerta[] = 'Imagem menor que uma folha A4: pode ter sido cortada.';
            }
        }

        $situacao = $reprova !== [] ? 'reprovada' : ($alerta !== [] ? 'alerta' : 'ok');

        return ['situacao' => $situacao, 'motivos' => array_merge($reprova, $alerta)];
    }

    /**
     * Grava as medidas e a decisão em cada página do volume.
     *
     * @param  array<int, array<string, mixed>>  $medidasPorOrdem  ordem_no_pdf => medidas (inclui dhash, quando houver)
     * @return array{ok: int, alerta: int, reprovada: int, libera_conferencia: bool}
     */
    public function avaliarVolume(Volume $volume, array $medidasPorOrdem, ?User $usuario = null): array
    {
        if ($volume->certificado()) {
            throw new RegraArquivistica('Volume certificado não passa de novo pelo controle de imagem.');
        }
        $contagem = ['ok' => 0, 'alerta' => 0, 'reprovada' => 0];

        DB::transaction(function () use ($volume, $medidasPorOrdem, &$contagem) {
            $paginas = Pagina::query()->where('volume_id', $volume->id)->whereNotNull('ordem_no_pdf')->get()->keyBy('ordem_no_pdf');
            foreach ($medidasPorOrdem as $ordem => $medidas) {
                $pagina = $paginas->get((int) $ordem);
                if (! $pagina) {
                    continue;
                }
                $resultado = $this->avaliar($medidas, $pagina->perfil_imagem ?? 'txt-pb');
                $pagina->update([
                    'dpi' => $medidas['dpi'] ?? null,
                    'inclinacao_graus' => isset($medidas['inclinacao']) ? round((float) $medidas['inclinacao'], 2) : null,
                    'controle_imagem' => $resultado['situacao'],
                    'controle_motivos' => $resultado['motivos'] ?: null,
                    'dhash' => isset($medidas['dhash']) && preg_match('/^[0-9a-f]{16}$/', (string) $medidas['dhash']) ? $medidas['dhash'] : null,
                ]);
                $contagem[$resultado['situacao']]++;
            }
        });

        $libera = $contagem['reprovada'] === 0;
        Auditoria::registrar($usuario?->id, 'imagem.controle', 'volume:'.$volume->id, $contagem + ['libera_conferencia' => $libera]);

        return $contagem + ['libera_conferencia' => $libera];
    }
}
