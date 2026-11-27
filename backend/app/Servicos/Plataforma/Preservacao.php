<?php

namespace App\Servicos\Plataforma;

use App\Models\Auditoria;
use App\Models\MedicaoArmazenamento;
use App\Models\Orgao;
use App\Models\RecebimentoEstacao;
use App\Models\VerificacaoIntegridade;
use App\Models\Volume;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Preservação digital do cliente: espaço usado (medido pelo sistema a partir dos arquivos guardados), previsão
 * de quando o espaço contratado acaba e verificação de integridade (recalcula o SHA-256 de cada PDF/A
 * certificado e compara com o gravado na certificação). Rodam pelos comandos agendados; nada é alterado.
 */
class Preservacao
{
    public const GB = 1073741824;

    public function medir(Orgao $orgao, ?int $usuarioId = null, ?string $ip = null): MedicaoArmazenamento
    {
        $disco = Storage::disk(config('acervium.certificacao.disco', 'local'));
        $local = Storage::disk('local');
        $bytes = 0;
        $arquivos = 0;
        $somar = function ($d, ?string $caminho) use (&$bytes, &$arquivos) {
            if ($caminho && $d->exists($caminho)) {
                $bytes += $d->size($caminho);
                $arquivos++;
            }
        };
        Volume::query()->whereHas('dossie', fn ($q) => $q->where('orgao_id', $orgao->id))
            ->select(['id', 'caminho_objeto', 'caminho_pdfa'])->chunkById(500, function ($volumes) use ($somar, $disco) {
                foreach ($volumes as $v) {
                    $somar($disco, $v->caminho_objeto);
                    $somar($disco, $v->caminho_pdfa);
                }
            });
        RecebimentoEstacao::query()->whereNull('volume_id')->whereHas('estacao', fn ($q) => $q->where('orgao_id', $orgao->id))
            ->select(['id', 'caminho'])->chunkById(500, function ($recebimentos) use ($somar, $local) {
                foreach ($recebimentos as $r) {
                    $somar($local, $r->caminho);
                }
            });
        $m = MedicaoArmazenamento::query()->create(['orgao_id' => $orgao->id, 'medido_em' => Carbon::now(), 'bytes' => $bytes, 'arquivos' => $arquivos]);
        Auditoria::registrar($usuarioId, 'plataforma.medicao', 'orgao:'.$orgao->sigla, ['bytes' => $bytes, 'arquivos' => $arquivos], $ip, orgaoId: $orgao->id);

        return $m;
    }

    public function verificarIntegridade(Orgao $orgao, int $limiteFalhasDetalhadas = 50, ?int $usuarioId = null, ?string $ip = null): VerificacaoIntegridade
    {
        $disco = Storage::disk(config('acervium.certificacao.disco', 'local'));
        $v = VerificacaoIntegridade::query()->create(['orgao_id' => $orgao->id, 'iniciada_em' => Carbon::now()]);
        $conferidos = $falhas = $ausentes = 0;
        $detalhes = [];
        Volume::query()->with('dossie:id,codigo')->where('status', 'certificado')->whereNotNull('hash_sha256')
            ->whereHas('dossie', fn ($q) => $q->where('orgao_id', $orgao->id))
            ->chunkById(200, function ($volumes) use ($disco, &$conferidos, &$falhas, &$ausentes, &$detalhes, $limiteFalhasDetalhadas) {
                foreach ($volumes as $vol) {
                    $rotulo = $vol->dossie->codigo.' v'.$vol->numero_volume;
                    if (! $vol->caminho_pdfa || ! $disco->exists($vol->caminho_pdfa)) {
                        $ausentes++;
                        if (count($detalhes) < $limiteFalhasDetalhadas) {
                            $detalhes[] = ['volume' => $rotulo, 'problema' => 'arquivo ausente'];
                        }

                        continue;
                    }
                    $fluxo = $disco->readStream($vol->caminho_pdfa);
                    $ctx = hash_init('sha256');
                    hash_update_stream($ctx, $fluxo);
                    fclose($fluxo);
                    $conferidos++;
                    if (! hash_equals($vol->hash_sha256, hash_final($ctx))) {
                        $falhas++;
                        if (count($detalhes) < $limiteFalhasDetalhadas) {
                            $detalhes[] = ['volume' => $rotulo, 'problema' => 'hash diferente do certificado'];
                        }
                    }
                }
            });
        $v->update(['concluida_em' => Carbon::now(), 'conferidos' => $conferidos, 'falhas' => $falhas, 'ausentes' => $ausentes, 'detalhes' => $detalhes ?: null]);
        Auditoria::registrar($usuarioId, 'plataforma.integridade', 'orgao:'.$orgao->sigla, ['conferidos' => $conferidos, 'falhas' => $falhas, 'ausentes' => $ausentes], $ip, orgaoId: $orgao->id);

        return $v;
    }

    /**
     * Espaço contratado × usado, crescimento por mês e data prevista em que o espaço acaba.
     *
     * @return array{contratado_bytes: int|null, usado_bytes: int, percentual: float|null, crescimento_mes_bytes: int|null, esgota_em: string|null, medido_em: string|null}
     */
    public function ocupacao(Orgao $orgao): array
    {
        $contrato = $orgao->contratoVigente();
        $gb = $contrato?->franquia('armazenamento_gb') ?: null;
        $contratado = $gb ? $gb * self::GB : null;
        $medicoes = $orgao->medicoes()->get(['medido_em', 'bytes']);
        $ultima = $medicoes->last();
        $usado = (int) ($ultima->bytes ?? 0);
        $crescimento = null;
        $esgota = null;
        $primeira = $medicoes->first();
        if ($primeira && $ultima && $ultima->medido_em->gt($primeira->medido_em)) {
            $dias = max(1, $primeira->medido_em->diffInDays($ultima->medido_em));
            $crescimento = (int) round(($ultima->bytes - $primeira->bytes) / $dias * 30);
            if ($contratado && $crescimento > 0 && $usado < $contratado) {
                $esgota = $ultima->medido_em->copy()->addDays((int) ceil(($contratado - $usado) / ($crescimento / 30)))->toDateString();
            }
        }

        return [
            'contratado_bytes' => $contratado,
            'usado_bytes' => $usado,
            'percentual' => $contratado ? round($usado / $contratado * 100, 1) : null,
            'crescimento_mes_bytes' => $crescimento,
            'esgota_em' => $esgota,
            'medido_em' => $ultima?->medido_em?->toDateTimeString(),
        ];
    }
}
