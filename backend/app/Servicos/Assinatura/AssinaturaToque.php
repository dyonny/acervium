<?php

namespace App\Servicos\Assinatura;

use App\Exceptions\RegraArquivistica;
use App\Models\AssinaturaVolume;
use App\Models\Auditoria;
use App\Models\Orgao;
use App\Models\User;
use App\Models\Volume;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Assinatura por toque (assinatura eletrônica, Lei 14.063/2020): quem pode abrir o volume desenha a assinatura
 * e confirma com a senha (a senha é conferida no controller). O sistema guarda o desenho, quem, quando, de onde
 * e o hash do PDF assinado, e gera uma versão nova: as páginas do volume com um carimbo de assinatura no rodapé
 * e a folha de assinaturas no fim. O PDF do volume (o certificado) nunca muda; cada nova assinatura gera outra
 * versão com todas as anteriores.
 */
class AssinaturaToque
{
    /** Situações em que o volume está pronto e não muda mais: só então pode ser assinado. */
    public const SITUACOES = ['certificado', 'sem_certificacao'];

    /** Tamanho máximo do desenho (PNG) enviado pelo navegador. */
    public const MAX_BYTES = 400_000;

    public function __construct(private GeradorPdfAssinado $gerador)
    {
    }

    public static function aceitaAssinatura(Volume $volume): bool
    {
        return in_array($volume->status, self::SITUACOES, true);
    }

    /** PDF do volume: o PDF/A do OCR quando existe; senão o capturado. Só o disco local. Nulo quando não há arquivo. */
    public static function arquivoBase(Volume $volume): ?string
    {
        foreach ([$volume->caminho_pdfa, $volume->caminho_objeto] as $caminho) {
            if ($caminho && ! str_starts_with($caminho, '/') && Storage::disk('local')->exists($caminho)) {
                return $caminho;
            }
        }

        return null;
    }

    /** Identificação da plataforma na folha de assinaturas e na conferência pública. */
    public static function plataforma(): string
    {
        return sprintf('PLATAFORMA ACERVIUM, OPERADA POR %s, CNPJ %s',
            (string) config('acervium.assinatura.operadora_nome'), (string) config('acervium.assinatura.operadora_cnpj'));
    }

    /** Papel de quem assina, como aparece no sistema (perfil do órgão ou equipe da plataforma). */
    public static function papel(User $usuario): string
    {
        return $usuario->perfil === 'plataforma'
            ? (string) config('acervium.papel_plataforma', 'Equipe da plataforma')
            : (string) config('acervium.perfis.'.$usuario->perfil.'.papel', (string) $usuario->perfil);
    }

    public function assinar(Volume $volume, User $usuario, string $desenho, ?string $ip = null, ?string $userAgent = null): AssinaturaVolume
    {
        $png = $this->png($desenho);

        // Uma assinatura por vez em cada volume (trava a linha do volume): a versão nova junta todas as anteriores.
        return DB::transaction(function () use ($volume, $usuario, $png, $ip, $userAgent) {
            $volume = Volume::query()->with('dossie')->lockForUpdate()->findOrFail($volume->id);
            if (! self::aceitaAssinatura($volume)) {
                throw new RegraArquivistica('Só volumes certificados ou arquivados sem certificação podem ser assinados: os outros ainda podem mudar.');
            }
            $base = self::arquivoBase($volume) ?? throw new RegraArquivistica('O PDF deste volume não está no servidor: não há o que assinar.');
            if (AssinaturaVolume::query()->ativas()->where('volume_id', $volume->id)->where('usuario_id', $usuario->id)->exists()) {
                throw new RegraArquivistica('Você já assinou este volume.');
            }

            $disco = Storage::disk('local');
            $codigo = Str::random(40);
            $pasta = 'assinaturas/'.$volume->id;
            $imagem = $pasta.'/'.$codigo.'.png';
            // A versão nova leva só as assinaturas ativas; as canceladas ficam no histórico, fora do PDF.
            $anteriores = AssinaturaVolume::query()->ativas()->where('volume_id', $volume->id)->orderBy('assinado_em')->orderBy('id')->get();
            $versao = AssinaturaVolume::query()->where('volume_id', $volume->id)->count() + 1;
            $pdf = sprintf('%s/%s-V%d-assinado-%d.pdf', $pasta, $volume->dossie->codigo, $volume->numero_volume, $versao);
            $agora = Carbon::now();
            $nome = (string) $usuario->name;
            $papel = self::papel($usuario);
            $hashBase = hash_file('sha256', $disco->path($base));

            $disco->put($imagem, $png);
            try {
                $assinaturas = $anteriores->map(fn (AssinaturaVolume $a) => [
                    'nome' => $a->nome, 'papel' => $a->papel, 'quando' => $a->assinado_em->format('d/m/Y H:i'),
                    'codigo' => $a->codigo, 'imagem' => $disco->path($a->caminho_imagem),
                ])->push([
                    'nome' => $nome, 'papel' => $papel, 'quando' => $agora->format('d/m/Y H:i'),
                    'codigo' => $codigo, 'imagem' => $disco->path($imagem),
                ])->values()->all();
                $paginas = $this->gerador->gerar($disco->path($base), $disco->path($pdf), [
                    'documento' => $volume->dossie->codigo.' · volume '.$volume->numero_volume,
                    'titulo' => (string) ($volume->meta_titulo ?: $volume->dossie->assunto),
                    'orgao' => (string) (Orgao::query()->whereKey($volume->dossie->orgao_id)->value('nome') ?? ''),
                    'hash_base' => $hashBase,
                    'url_verificacao' => route('assinatura.verificar', $codigo),
                    'plataforma' => self::plataforma(),
                    'assinaturas' => $assinaturas,
                ]);
                if (! $disco->exists($pdf)) {
                    throw new RegraArquivistica('A versão assinada não foi gerada. Tente de novo; se continuar, avise o suporte.');
                }

                $assinatura = AssinaturaVolume::query()->create([
                    'volume_id' => $volume->id,
                    'orgao_id' => $volume->dossie->orgao_id,
                    'usuario_id' => $usuario->id,
                    'nome' => $nome,
                    'papel' => $papel,
                    'codigo' => $codigo,
                    'caminho_imagem' => $imagem,
                    'hash_base' => $hashBase,
                    'caminho_pdf' => $pdf,
                    'hash_pdf' => hash_file('sha256', $disco->path($pdf)),
                    'paginas_pdf' => $paginas['paginas'] ?: null,
                    'paginas_folha' => max(1, $paginas['paginas_folha']),
                    'ip' => $ip,
                    'user_agent' => $userAgent !== null ? mb_substr($userAgent, 0, 255) : null,
                    'assinado_em' => $agora,
                ]);
            } catch (Throwable $e) {
                $disco->delete([$imagem, $pdf]);
                throw $e;
            }
            Auditoria::registrar($usuario->id, 'volume.assinado', 'volume:'.$volume->id, [
                'dossie' => $volume->dossie->codigo, 'volume' => $volume->numero_volume,
                'codigo' => mb_substr($codigo, 0, 8), 'hash_pdf' => $assinatura->hash_pdf,
            ], $ip, $userAgent);

            return $assinatura;
        });
    }

    /** Quem assinou cancela a própria assinatura; gestora e admin do órgão cancelam a de qualquer pessoa. */
    public static function podeCancelar(AssinaturaVolume $assinatura, User $usuario): bool
    {
        return ! $assinatura->cancelada()
            && ($assinatura->usuario_id === $usuario->id || in_array($usuario->perfil, ['gestora', 'admin'], true));
    }

    /**
     * Cancela uma assinatura: nada é apagado (o desenho, as versões em PDF e o registro continuam); a assinatura
     * fica marcada como cancelada, a conferência pública mostra o cancelamento e a pessoa pode assinar de novo.
     */
    public function cancelar(AssinaturaVolume $assinatura, User $usuario, string $motivo, ?string $ip = null, ?string $userAgent = null): AssinaturaVolume
    {
        $motivo = trim(preg_replace('/\s+/u', ' ', $motivo) ?? '');
        if (mb_strlen($motivo) < 5) {
            throw new RegraArquivistica('Escreva o motivo do cancelamento.');
        }

        return DB::transaction(function () use ($assinatura, $usuario, $motivo, $ip, $userAgent) {
            Volume::query()->lockForUpdate()->findOrFail($assinatura->volume_id);
            $assinatura = AssinaturaVolume::query()->lockForUpdate()->findOrFail($assinatura->id);
            if ($assinatura->cancelada()) {
                throw new RegraArquivistica('Esta assinatura já foi cancelada.');
            }
            if (! self::podeCancelar($assinatura, $usuario)) {
                throw new RegraArquivistica('Só quem assinou, a gestora ou o administrador podem cancelar esta assinatura.');
            }
            $assinatura->forceFill([
                'cancelada_em' => Carbon::now(),
                'cancelada_por' => $usuario->id,
                'motivo_cancelamento' => mb_substr($motivo, 0, 500),
            ])->save();
            Auditoria::registrar($usuario->id, 'assinatura.cancelada', 'volume:'.$assinatura->volume_id, [
                'codigo' => mb_substr($assinatura->codigo, 0, 8), 'assinante' => $assinatura->usuario_id,
                'propria' => $assinatura->usuario_id === $usuario->id, 'motivo' => mb_substr($motivo, 0, 200),
            ], $ip, $userAgent);

            return $assinatura;
        });
    }

    /** Assinaturas que estão na folha da versão gerada por esta assinatura: as anteriores ainda ativas naquele momento. */
    public static function naVersaoDe(AssinaturaVolume $assinatura): \Illuminate\Support\Collection
    {
        return AssinaturaVolume::query()->where('volume_id', $assinatura->volume_id)->where('id', '<=', $assinatura->id)
            ->where(fn ($q) => $q->whereNull('cancelada_em')->orWhere('cancelada_em', '>', $assinatura->assinado_em)->orWhere('id', $assinatura->id))
            ->orderBy('assinado_em')->orderBy('id')->get();
    }

    /** O desenho chega como data URL PNG; confere formato, tamanho e dimensões antes de gravar. */
    private function png(string $desenho): string
    {
        $prefixo = 'data:image/png;base64,';
        $bytes = str_starts_with($desenho, $prefixo) ? base64_decode(substr($desenho, strlen($prefixo)), true) : false;
        if ($bytes === false || $bytes === '' || ! str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) {
            throw new RegraArquivistica('A assinatura não chegou: desenhe de novo e confirme.');
        }
        if (strlen($bytes) > self::MAX_BYTES) {
            throw new RegraArquivistica('O desenho da assinatura ficou grande demais: limpe e desenhe de novo.');
        }
        $medidas = @getimagesizefromstring($bytes);
        if (! $medidas || $medidas[0] < 100 || $medidas[1] < 40 || $medidas[0] > 4000 || $medidas[1] > 2000) {
            throw new RegraArquivistica('A assinatura não chegou: desenhe de novo e confirme.');
        }

        return $bytes;
    }
}
