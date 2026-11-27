<?php

namespace App\Servicos\Estacao;

use App\Exceptions\RegraArquivistica;
use App\Models\Auditoria;
use App\Models\Estacao;
use App\Models\RecebimentoEstacao;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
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
        // Só envio de estação conhecida e com assinatura válida vai para a trilha (imutável); o resto vai para o log,
        // para ninguém de fora encher a auditoria. A resposta é a mesma nos dois casos (não revela quais estações existem).
        $recusar = function (string $motivo) use ($campos, $ip, &$estacao) {
            Auditoria::registrar(null, 'estacao.recusado', 'estacao:'.$estacao->codigo, ['motivo' => $motivo, 'id_local' => mb_substr((string) ($campos['id_local'] ?? ''), 0, 64)], $ip, orgaoId: $estacao->orgao_id);

            return new RegraArquivistica($motivo);
        };
        $esperada = self::assinar($campos, $estacao?->ativa ? $estacao->chave : str_repeat('0', 64));
        if (! $estacao || ! $estacao->ativa || ! is_string($campos['assinatura'] ?? null) || ! hash_equals($esperada, $campos['assinatura'])) {
            Log::warning('Envio de estação recusado: assinatura ou estação inválida.', ['ip' => $ip]);

            throw new RegraArquivistica('Envio não autenticado: estação ou assinatura inválida.');
        }
        if (in_array(\App\Models\Orgao::query()->whereKey($estacao->orgao_id)->value('situacao'), ['suspenso', 'encerramento', 'encerrado'], true)) {
            throw $recusar('O cliente desta estação está suspenso ou em encerramento: envio recusado.');
        }
        if (! \App\Support\Modulos::ativo($estacao->orgao_id, 'estacao')) {
            throw $recusar('O plano do cliente não inclui a estação de escaneamento.');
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
        // O conteúdo precisa ser de fato PDF ou TIFF (assinatura mágica), não só a extensão declarada.
        $inicio = (string) file_get_contents($caminhoTemp, false, null, 0, 5);
        $ehPdf = str_starts_with($inicio, '%PDF-');
        $ehTiff = str_starts_with($inicio, "II*\0") || str_starts_with($inicio, "MM\0*");
        if (($extensao === 'pdf' && ! $ehPdf) || ($extensao !== 'pdf' && ! $ehTiff)) {
            throw $recusar('O conteúdo do arquivo não é '.($extensao === 'pdf' ? 'PDF' : 'TIFF').'.');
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
        ], $ip, orgaoId: $estacao->orgao_id);

        return ['recebimento' => $recebimento, 'novo' => true];
    }
}
