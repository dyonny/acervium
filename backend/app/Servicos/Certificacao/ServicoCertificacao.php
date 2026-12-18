<?php

namespace App\Servicos\Certificacao;

use App\Exceptions\RegraArquivistica;
use App\Models\Auditoria;
use App\Models\Dossie;
use App\Models\Juntada;
use App\Models\MetadadoVersao;
use App\Models\User;
use App\Models\Volume;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Certificação e o que vem depois dela (seções 7 e 10; decisão D4):
 * - certificar(): só com a contagem de folhas conferida ou justificada e os 13 metadados do Decreto
 *   preenchidos; calcula o SHA-256 do PDF/A, assina, carimba e trava o volume;
 * - justificar(): libera a diferença de folhas com quem justificou e por quê;
 * - arquivarSemCertificar(): conclui sem certificar, com motivo (o volume pode ser certificado depois);
 * - corrigirMetadado(): volume certificado não muda; a correção vira nova versão, com motivo;
 * - juntar(): documento novo entra como volume novo; os anteriores não mudam.
 * Tudo vai para a trilha de auditoria.
 */
class ServicoCertificacao
{
    public function __construct(private Assinador $assinador, private CarimboTempo $carimbo)
    {
    }

    /**
     * Conclui o volume sem a certificação do Decreto 10.278 (ex.: documento que já nasceu digital). Ele continua
     * pesquisável, mas a cópia não substitui o papel. Pode ser certificado depois: certificar() aceita este status.
     */
    public function arquivarSemCertificar(Volume $volume, User $usuario, string $motivo, ?string $observacao = null, ?string $ip = null): Volume
    {
        if (! array_key_exists($motivo, Volume::MOTIVOS_SEM_CERTIFICACAO)) {
            throw new RegraArquivistica('Motivo inválido: escolha um dos motivos da lista.');
        }
        $volume = DB::transaction(function () use ($volume, $usuario, $motivo, $observacao) {
            $volume = Volume::query()->lockForUpdate()->findOrFail($volume->id);
            if ($volume->certificado()) {
                throw new RegraArquivistica('Este volume já está certificado.');
            }
            if ($volume->status !== 'em_conferencia') {
                throw new RegraArquivistica('Só volume conferido, com o OCR pronto, pode ser arquivado sem certificar: espere o OCR terminar.');
            }
            $volume->update([
                'status' => 'sem_certificacao', 'motivo_sem_certificacao' => $motivo,
                'observacao_sem_certificacao' => filled($observacao) ? mb_substr(trim((string) $observacao), 0, 500) : null,
                'arquivado_por' => $usuario->id, 'arquivado_em' => Carbon::now(),
            ]);

            return $volume;
        });
        Auditoria::registrar($usuario->id, 'volume.sem_certificacao', 'volume:'.$volume->id, [
            'motivo' => $motivo, 'observacao' => $volume->observacao_sem_certificacao, 'nato_digital' => (bool) $volume->nato_digital,
        ], $ip);

        return $volume;
    }

    public function justificar(Volume $volume, User $usuario, string $motivo, ?string $ip = null): Volume
    {
        $motivo = trim($motivo);
        if (mb_strlen($motivo) < 10) {
            throw new RegraArquivistica('Descreva a diferença de folhas com pelo menos 10 caracteres.');
        }
        // Trava o volume: entre a leitura e a gravação ele não pode ter sido certificado.
        $volume = DB::transaction(function () use ($volume, $usuario, $motivo) {
            $volume = Volume::query()->lockForUpdate()->findOrFail($volume->id);
            if ($volume->certificado()) {
                throw new RegraArquivistica('Volume certificado não muda.');
            }
            $volume->update(['justificativa_contagem' => $motivo, 'justificado_por' => $usuario->id]);

            return $volume;
        });
        Auditoria::registrar($usuario->id, 'volume.justificado', 'volume:'.$volume->id, [
            'declaradas' => $volume->folhas_declaradas, 'lidas' => $volume->folhas_lidas, 'motivo' => $motivo,
        ], $ip);

        return $volume;
    }

    public function certificar(Volume $volume, User $usuario, ?string $ip = null): Volume
    {
        return DB::transaction(function () use ($volume, $usuario, $ip) {
            $volume = Volume::query()->lockForUpdate()->findOrFail($volume->id);
            if ($volume->certificado()) {
                throw new RegraArquivistica('Este volume já está certificado.');
            }
            if (! $volume->contagemLiberada()) {
                throw new RegraArquivistica("As folhas declaradas ({$volume->folhas_declaradas}) e lidas ({$volume->folhas_lidas}) não batem. Justifique a diferença antes de certificar.");
            }
            $vazios = $volume->metadadosVazios(['hash_sha256']);
            if ($vazios !== []) {
                throw new RegraArquivistica('Volume não certifica com metadado vazio: '.implode(', ', $vazios).'.');
            }
            $disco = Storage::disk(config('acervium.certificacao.disco', 'local'));
            // Certifica-se o PDF/A gerado pelo OCR, nunca o arquivo bruto do scanner (D4).
            if (! $volume->caminho_pdfa || ! $disco->exists($volume->caminho_pdfa)) {
                throw new RegraArquivistica('O PDF/A do volume ainda não foi gerado pelo OCR.');
            }

            // Hash em fluxo: volume grande não precisa caber na memória do PHP.
            $fluxo = $disco->readStream($volume->caminho_pdfa);
            $contexto = hash_init('sha256');
            hash_update_stream($contexto, $fluxo);
            fclose($fluxo);
            $hash = hash_final($contexto);
            $assinatura = $this->assinador->assinar($hash);
            $carimbo = $this->carimbo->carimbar($hash);
            $assinatura['carimbo'] = ['token' => $carimbo['token'], 'autoridade' => $carimbo['autoridade']];

            $volume->forceFill([
                'hash_sha256' => $hash,
                'assinatura_info' => $assinatura,
                'carimbo_tempo' => $carimbo['momento'],
                'certificado_em' => Carbon::now(),
                // Bloqueio contra exclusão pelo prazo da classe (seção 10, regra 7); nulo = permanente.
                'retencao_ate' => $volume->dossie->classe?->fimDaGuarda((int) $volume->dossie->ano)?->toDateString(),
                'status' => 'certificado',
            ])->save();

            Auditoria::registrar($usuario->id, 'volume.certificado', 'volume:'.$volume->id, [
                'hash' => $hash, 'assinatura' => $assinatura['tipo'] ?? null, 'justificativa' => $volume->justificativa_contagem,
            ], $ip);

            return $volume;
        });
    }

    /**
     * @param  array<string, string>  $campos  colunas meta_* com o valor corrigido
     */
    public function corrigirMetadado(Volume $volume, User $usuario, array $campos, string $motivo, ?string $ip = null): MetadadoVersao
    {
        if (! $volume->certificado()) {
            throw new RegraArquivistica('Volume ainda não certificado: corrija direto na conferência.');
        }
        if (mb_strlen(trim($motivo)) < 10) {
            throw new RegraArquivistica('Informe o motivo da correção com pelo menos 10 caracteres.');
        }
        $permitidos = array_diff(array_keys(Volume::METADADOS_DECRETO), ['hash_sha256']);
        $invalidos = array_diff(array_keys($campos), $permitidos);
        if ($campos === [] || $invalidos !== []) {
            throw new RegraArquivistica('Só os metadados do Decreto podem ser corrigidos; o hash nunca muda.');
        }

        return DB::transaction(function () use ($volume, $usuario, $campos, $motivo, $ip) {
            $anterior = $volume->versoesMetadados()->latest('versao')->first();
            $base = $anterior?->campos ?? $volume->only(array_keys($campos));
            $versao = MetadadoVersao::query()->create([
                'volume_id' => $volume->id,
                'versao' => ($anterior?->versao ?? 0) + 1,
                'campos' => array_merge($base, $campos),
                'motivo' => trim($motivo),
                'usuario_id' => $usuario->id,
                'criado_em' => Carbon::now(),
            ]);
            Auditoria::registrar($usuario->id, 'metadado.alterado', 'volume:'.$volume->id, [
                'versao' => $versao->versao, 'campos' => array_keys($campos), 'motivo' => trim($motivo),
            ], $ip);

            return $versao;
        });
    }

    public function juntar(Dossie $dossie, User $usuario, string $motivo, int $folhas, ?string $ip = null): Volume
    {
        if (mb_strlen(trim($motivo)) < 5 || $folhas < 1 || $folhas > 2000) {
            throw new RegraArquivistica('Informe o motivo da juntada e de 1 a 2.000 folhas.');
        }

        return DB::transaction(function () use ($dossie, $usuario, $motivo, $folhas, $ip) {
            $ultimo = $dossie->volumes()->reorder()->orderByDesc('numero_volume')->first();
            $inicio = ($ultimo?->folha_final ?? 0) + 1;
            $volume = Volume::query()->create([
                'dossie_id' => $dossie->id,
                'numero_volume' => ($ultimo?->numero_volume ?? 0) + 1,
                'folha_inicial' => $inicio,
                'folha_final' => $inicio + $folhas - 1,
                'status' => 'capturado',
            ]);
            Juntada::query()->create(['dossie_id' => $dossie->id, 'volume_novo_id' => $volume->id, 'motivo' => trim($motivo), 'data' => Carbon::today(), 'usuario_id' => $usuario->id]);
            Auditoria::registrar($usuario->id, 'volume.juntada', 'dossie:'.$dossie->codigo, ['volume' => $volume->numero_volume, 'folhas' => $folhas, 'motivo' => trim($motivo)], $ip);

            return $volume;
        });
    }
}
