<?php

namespace App\Models;

use App\Exceptions\RegraArquivistica;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Configuração por órgão (especificação, seção 3; decisões D1 e D2).
 * - organization_model: folders | metadata | hybrid (padrão hybrid). Trocar não move arquivo: só muda a visão.
 * - ordem_pastas: ordem dos níveis das pastas virtuais no híbrido.
 * - módulos de IA desligados por padrão; "organizado pela IA" só com o módulo de classificação ligado.
 * - sigilosos e saúde nunca saem do servidor: regra fixa, sempre presente em nuncaSai().
 */
class ConfiguracaoOrgao extends Model
{
    public const MODELOS = ['folders', 'metadata', 'hybrid'];

    public const NIVEIS = ['secretaria', 'classe', 'ano'];

    public const MODULOS = ['paddle_ocr_vl', 'classificacao_api', 'leitura_imagem', 'assistente'];

    public const NUNCA_SAI_FIXO = ['sigiloso', 'saude'];

    protected $table = 'configuracoes_orgao';

    protected $guarded = [];

    protected $casts = [
        'ordem_pastas' => 'array',
        'modulos_ia' => 'array',
        'nunca_sai' => 'array',
        'limite_confianca' => 'float',
        'ocr_paralelo' => 'integer',
    ];

    protected $attributes = [
        'organization_model' => 'hybrid',
        'modo_separacao_padrao' => 'separadores',
        'limite_confianca' => 0.85,
        'ocr_paralelo' => 4,
    ];

    protected static function booted(): void
    {
        static::saving(function (self $c) {
            if (! in_array($c->organization_model, self::MODELOS, true)) {
                throw new RegraArquivistica('Modelo de organização inválido. Use pastas, metadados ou híbrido.');
            }
            $ordem = $c->ordem_pastas ?? self::NIVEIS;
            $ordenada = $ordem;
            sort($ordenada);
            $esperada = self::NIVEIS;
            sort($esperada);
            if ($ordenada !== $esperada) {
                throw new RegraArquivistica('A ordem das pastas precisa ter secretaria, classe e ano, uma vez cada.');
            }
            if ($c->limite_confianca < 0.5 || $c->limite_confianca > 0.99) {
                throw new RegraArquivistica('O limite de confiança vai de 50% a 99%.');
            }
            if (! in_array($c->modo_separacao_padrao, Lote::MODOS, true)) {
                throw new RegraArquivistica('Modo de separação padrão inválido.');
            }
            if ($c->modo_separacao_padrao === 'ia' && ! $c->moduloLigado('classificacao_api')) {
                throw new RegraArquivistica('O modo "organizado pela IA" exige o módulo de classificação ligado.');
            }
            foreach (array_keys($c->modulos_ia ?? []) as $modulo) {
                if (! in_array($modulo, self::MODULOS, true)) {
                    throw new RegraArquivistica('Módulo de IA desconhecido: '.$modulo.'.');
                }
            }
        });
    }

    public static function paraOrgao(Orgao|int $orgao): self
    {
        $id = $orgao instanceof Orgao ? $orgao->id : $orgao;

        return self::query()->firstOrCreate(['orgao_id' => $id], ['ordem_pastas' => self::NIVEIS, 'modulos_ia' => [], 'nunca_sai' => []]);
    }

    public function orgao(): BelongsTo
    {
        return $this->belongsTo(Orgao::class);
    }

    /** Módulo de IA ligado na configuração E incluído no plano do cliente agora (plano rebaixado desliga). */
    public function moduloLigado(string $modulo): bool
    {
        $doPlano = ['paddle_ocr_vl' => 'ocr_ia', 'leitura_imagem' => 'ocr_ia', 'classificacao_api' => 'classificacao_ia', 'assistente' => 'assistente'][$modulo] ?? $modulo;

        return (bool) (($this->modulos_ia ?? [])[$modulo] ?? false) && \App\Support\Modulos::ativo($this->orgao_id, $doPlano);
    }

    /** Níveis da árvore do Acervo conforme o modelo: fixos em pastas, nenhum em metadados, configuráveis no híbrido. */
    public function niveisDaArvore(): array
    {
        return match ($this->organization_model) {
            'folders' => self::NIVEIS,
            'metadata' => [],
            default => $this->ordem_pastas ?? self::NIVEIS,
        };
    }

    /** @return list<string> Sigilos e categorias que nunca saem do servidor, com os fixos sempre incluídos. */
    public function nuncaSai(): array
    {
        return array_values(array_unique(array_merge(self::NUNCA_SAI_FIXO, $this->nunca_sai ?? [])));
    }
}
