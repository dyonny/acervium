<?php

namespace App\Servicos\Estacao;

use App\Exceptions\RegraArquivistica;
use App\Models\Auditoria;
use App\Models\Estacao;
use App\Models\RecebimentoEstacao;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Recebe o que uma estação de escaneamento capturou sem internet (seção 13, item 12; worker/estacao).
 *
 * A estação guarda cada arquivo num diário local (SQLite) e envia quando a rede volta. Cada envio é assinado
 * com HMAC-SHA256 pelo segredo da estação sobre a linha canônica abaixo; o servidor confere a assinatura,
 * a janela de tempo (contra reenvio de mensagem antiga), o SHA-256 do arquivo e o tamanho. Reenvio do mesmo
 * id_local devolve o recebimento já gravado (idempotente), então a estação pode repetir sem medo de duplicar.
 *
 *   recebimento|<estação>|<id_local>|<lote>|<arquivo>|<sha256>|<bytes>|<páginas>|<capturado_em>|<momento>
 */
class ReceberDaEstacao
{
    public const JANELA_SEGUNDOS = 600;

    public const EXTENSOES = ['pdf', 'tif', 'tiff'];

    /** @param array<string, mixed> $c */
    public static function linhaCanonica(array $c): string
    {
        return implode('|', ['recebimento', $c['estacao'] ?? '', $c['id_local'] ?? '', $c['lote'] ?? '', $c['arquivo'] ?? '', $c['sha256'] ?? '', $c['bytes'] ?? '', $c['paginas'] ?? '', $c['capturado_em'] ?? '', $c['momento'] ?? '']);
    }

    public static function assinar(array $campos, string $chave): string
    {
        return hash_hmac('sha256', self::linhaCanonica($campos), $chave);
    }

    /**
     * @param  array<string, mixed>  $campos  estacao, id_local, lote, arquivo, sha256, bytes, paginas, capturado_em, momento, assinatura
     * @return array{recebimento: RecebimentoEstacao, novo: bool}
     */
    public function receber(array $campos, UploadedFile $arquivo, ?string $ip = null): array
    {
        $estacao = Estacao::query()->where('codigo', (string) ($campos['estacao'] ?? ''))->first();
        $recusar = function (string $motivo) use ($campos, $ip) {
            Auditoria::registrar(null, 'estacao.recusado', 'estacao:'.mb_substr((string) ($campos['estacao'] ?? '?'), 0, 40), ['motivo' => $motivo, 'id_local' => mb_substr((string) ($campos['id_local'] ?? ''), 0, 64)], $ip);

            return new RegraArquivistica($motivo);
        };
        if (! $estacao || ! $estacao->ativa) {
            throw $recusar('Estação desconhecida ou desativada.');
        }
        $esperada = self::assinar($campos, $estacao->chave);
        if (! is_string($campos['assinatura'] ?? null) || ! hash_equals($esperada, $campos['assinatura'])) {
            throw $recusar('Assinatura do envio inválida.');
        }
        try {
            $momento = Carbon::parse((string) $campos['momento']);
            $capturado = Carbon::parse((string) $campos['capturado_em']);
        } catch (\Throwable) {
            throw $recusar('Data do envio inválida.');
        }
        if (abs(Carbon::now()->diffInSeconds($momento, false)) > self::JANELA_SEGUNDOS) {
            throw $recusar('Envio fora da janela de tempo: confira o relógio da estação.');
        }

        $existente = RecebimentoEstacao::query()->where('estacao_id', $estacao->id)->where('id_local', $campos['id_local'])->first();
        if ($existente) {
            $estacao->update(['ultimo_contato_em' => Carbon::now()]);

            return ['recebimento' => $existente, 'novo' => false];
        }

        $extensao = strtolower(pathinfo((string) $campos['arquivo'], PATHINFO_EXTENSION));
        if (! in_array($extensao, self::EXTENSOES, true)) {
            throw $recusar('Tipo de arquivo não aceito: envie PDF ou TIFF.');
        }
        $caminhoTemp = $arquivo->getRealPath();
        if ($caminhoTemp === false || filesize($caminhoTemp) !== (int) $campos['bytes'] || ! hash_equals((string) $campos['sha256'], hash_file('sha256', $caminhoTemp))) {
            throw $recusar('O arquivo chegou diferente do que a estação declarou (tamanho ou SHA-256).');
        }

        // Nome no servidor = SHA-256 (nunca o nome enviado), dentro da pasta da estação.
        $pasta = 'entrada/estacoes/'.$estacao->codigo;
        $nome = $campos['sha256'].'.'.$extensao;
        Storage::disk('local')->putFileAs($pasta, $arquivo, $nome);
        $recebimento = RecebimentoEstacao::query()->create([
            'estacao_id' => $estacao->id, 'id_local' => $campos['id_local'], 'lote_codigo' => ($campos['lote'] ?? '') !== '' ? $campos['lote'] : null,
            'arquivo' => mb_substr(basename((string) $campos['arquivo']), 0, 180), 'sha256' => $campos['sha256'], 'bytes' => (int) $campos['bytes'],
            'paginas' => ($campos['paginas'] ?? '') !== '' ? (int) $campos['paginas'] : null,
            'caminho' => $pasta.'/'.$nome, 'capturado_em' => $capturado,
        ]);
        $estacao->update(['ultimo_contato_em' => Carbon::now()]);
        Auditoria::registrar(null, 'estacao.recebido', 'estacao:'.$estacao->codigo, [
            'id_local' => $recebimento->id_local, 'lote' => $recebimento->lote_codigo, 'sha256' => $recebimento->sha256, 'bytes' => $recebimento->bytes,
        ], $ip);

        return ['recebimento' => $recebimento, 'novo' => true];
    }
}
