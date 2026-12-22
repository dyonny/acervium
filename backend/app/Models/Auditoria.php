<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Trilha de auditoria append-only. Cada registro guarda o hash do anterior.
 * Alterar ou apagar qualquer linha quebra a cadeia, e verificarCadeia() acusa.
 */
class Auditoria extends Model
{
    /** Ações gravadas hoje. O filtro da consulta aceita só estes valores. */
    public const ACOES = [
        'login.ok', 'login.falha', 'login.bloqueado', 'logout',
        'documentos.listado', 'documento.visualizado', 'documento.negado', 'documento.nao_encontrado',
        // Modelo vendável (especificação, seção 10, regra 8): ver, baixar, alterar metadado, exportar,
        // pedir descarte e mudar configuração, além das etapas de captura e certificação.
        'dossies.listado', 'dossie.visualizado', 'dossie.negado', 'dossie.nao_encontrado', 'busca.folhas',
        'documento.baixado', 'metadado.alterado', 'exportacao', 'descarte.pedido', 'descarte.recusado',
        'configuracao.alterada', 'volume.justificado', 'volume.certificado', 'volume.assinado', 'volume.pdf_assinado_aberto', 'assinatura.cancelada', 'volume.juntada', 'ocr.resultado',
        // Seções 12 e 13: gestão do contrato, custódia do original, LAI, estações e assistente.
        'imagem.controle', 'amostragem.sorteada', 'amostragem.decidida', 'original.retirado', 'original.devolvido',
        'dossie.congelado', 'dossie.liberado', 'relacao.consultada', 'lai.pedido', 'lai.prorrogado', 'lai.respondido',
        'lai.tarja', 'lai.publicada', 'lai.despublicada',
        // Painel da plataforma: o que a equipe da plataforma muda no cliente aparece na trilha do cliente.
        'plataforma.cliente_criado', 'plataforma.cliente_alterado', 'plataforma.contrato', 'plataforma.modulos', 'plataforma.implantacao',
        'plataforma.preservacao', 'plataforma.encerramento', 'plataforma.integridade', 'plataforma.medicao', 'plataforma.propostas_consultadas',
        'plataforma.usuario_criado', 'plataforma.segundo_fator_renovado',
        'segundo_fator.ativado', 'segundo_fator.desativado', 'segundo_fator.codigos_gerados', 'segundo_fator.recuperacao_usada', 'usuario.segundo_fator_redefinido', 'devolucao.relatorio', 'caixa.movimentada', 'alertas.gerados', 'estacao.recebido', 'estacao.recusado', 'estacao.vinculado', 'caixa.lida',
        'assistente.proposta', 'assistente.decidida', 'devolucao', 'medicao.boletim', 'produtividade.consultada', 'duplicatas.consultadas',
    ];

    protected $table = 'auditoria';

    /** Atributo da requisição com o órgão do usuário logado (definido pelo middleware ExigeOrgao). */
    public const ATRIBUTO_ORGAO = 'acervium.orgao';

    /** Versão do cálculo do hash usada nos registros novos (ver calcularHash). */
    public const VERSAO_HASH = 2;

    /** Quantas vezes registrar() tenta gravar quando o banco desfaz a gravação por concorrência. */
    public const TENTATIVAS = 5;

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'detalhes' => 'array',
        'registrado_em' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Auditoria é somente leitura.'));
        static::deleting(fn () => throw new LogicException('Auditoria não pode ser apagada.'));
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    /**
     * Grava um evento. A cadeia é serializada com bloqueio de linha, para que dois
     * registros simultâneos não recebam o mesmo hash anterior.
     *
     * Dois registros no mesmo instante podem disputar o bloqueio do fim da tabela e o banco
     * desfaz um deles (deadlock). Esse é refeito do zero, lendo de novo o último hash, até
     * TENTATIVAS vezes: a cadeia continua íntegra e a tela não dá erro. Dentro de uma transação
     * maior não há como refazer só este trecho, e o erro sobe para quem a abriu.
     *
     * @param  array<string, mixed>  $detalhes
     */
    public static function registrar(?int $usuarioId, string $acao, ?string $alvo = null, array $detalhes = [], ?string $ip = null, ?string $userAgent = null, ?int $orgaoId = null): self
    {
        return DB::transaction(function () use ($usuarioId, $acao, $alvo, $detalhes, $ip, $userAgent, $orgaoId) {
            $ultimo = self::query()->lockForUpdate()->orderByDesc('id')->first();
            $anterior = $ultimo?->hash;
            $momento = Carbon::now()->startOfSecond();

            // Órgão do registro: o informado (serviço sem usuário, como estação e alertas), senão o do usuário,
            // senão o da requisição. Nada fica guardado entre requisições.
            $orgaoId ??= $usuarioId !== null ? User::query()->whereKey($usuarioId)->value('orgao_id') : null;
            $orgaoId ??= app()->bound('request') ? request()->attributes->get(self::ATRIBUTO_ORGAO) : null;
            $registro = new self([
                'usuario_id' => $usuarioId,
                'orgao_id' => $orgaoId,
                'versao_hash' => self::VERSAO_HASH,
                'acao' => $acao,
                'alvo' => $alvo,
                'ip' => $ip,
                'user_agent' => $userAgent !== null ? mb_substr($userAgent, 0, 255) : null,
                'detalhes' => $detalhes ?: null,
                'hash_anterior' => $anterior,
                'registrado_em' => $momento,
            ]);
            $registro->hash = self::calcularHash($registro, $anterior);
            $registro->save();

            return $registro;
        }, self::TENTATIVAS);
    }

    /** Recalcula toda a cadeia. Retorna o id do primeiro registro inválido, ou null se íntegra. */
    public static function verificarCadeia(): ?int
    {
        $anterior = null;
        foreach (self::query()->orderBy('id')->cursor() as $registro) {
            if ($registro->hash_anterior !== $anterior || $registro->hash !== self::calcularHash($registro, $anterior)) {
                return $registro->id;
            }
            $anterior = $registro->hash;
        }

        return null;
    }

    private static function calcularHash(self $r, ?string $anterior): string
    {
        $corpo = implode('|', [
            $anterior ?? '',
            $r->usuario_id ?? '',
            $r->acao,
            $r->alvo ?? '',
            $r->ip ?? '',
            json_encode($r->detalhes ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $r->registrado_em->format('Y-m-d H:i:s'),
        ]);
        // Versão 2 do hash (registros novos): o órgão entra no hash, então trocar ou apagar o órgão de um
        // evento (escondê-lo de um cliente ou atribuí-lo a outro) quebra a cadeia. Versão 1: registros antigos.
        if ((int) ($r->versao_hash ?? 1) >= 2) {
            $corpo .= '|o'.($r->orgao_id ?? '');
        }

        return hash('sha256', $corpo);
    }
}
