<?php

namespace App\Models;

use App\Exceptions\RegraArquivistica;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Volume: nível certificado, um PDF/A cada (especificação, seção 4; D4).
 * Depois de certificado o registro é imutável (seção 10, regra 2): correção de metadado vira
 * nova versão em metadado_versoes, e documento novo entra por juntada, como outro volume.
 */
class Volume extends Model
{
    public const STATUS = ['capturado', 'em_conferencia', 'certificado', 'bloqueado', 'sem_certificacao'];

    /**
     * Motivos para concluir sem a certificação do Decreto 10.278. Sem ela, a cópia digital não substitui o papel:
     * o volume fica pesquisável e consultável, mas o papel não pode ser descartado com base nele.
     */
    public const MOTIVOS_SEM_CERTIFICACAO = [
        'nato_digital' => 'Nasceu digital (não é cópia de um papel)',
        'so_consulta' => 'Digitalizado só para consulta',
        'papel_mantido' => 'O papel original será mantido',
    ];

    /** Decreto 10.278, Anexo II: os 13 metadados obrigatórios para órgão público, coluna => rótulo. */
    public const METADADOS_DECRETO = [
        'meta_assunto' => 'Assunto',
        'meta_autor' => 'Autor',
        'meta_data_digitalizacao' => 'Data da digitalização',
        'meta_local_digitalizacao' => 'Local da digitalização',
        'meta_identificador' => 'Identificador do documento digital',
        'meta_responsavel_digitalizacao' => 'Responsável pela digitalização',
        'meta_titulo' => 'Título',
        'meta_tipo_documental' => 'Tipo documental',
        'hash_sha256' => 'Hash (checksum) da imagem',
        'meta_classe' => 'Classe',
        'meta_data_producao_original' => 'Data de produção do original',
        'meta_destinacao_prevista' => 'Destinação prevista',
        'meta_genero' => 'Gênero',
        'meta_prazo_guarda' => 'Prazo de guarda',
    ];

    protected $table = 'volumes';

    /** Hash, assinatura e carimbo só entram pela certificação (forceFill), nunca por atribuição em massa. */
    protected $guarded = ['hash_sha256', 'assinatura_info', 'carimbo_tempo', 'certificado_em'];

    protected $casts = [
        'assinatura_info' => 'array',
        'carimbo_tempo' => 'datetime',
        'certificado_em' => 'datetime',
        'meta_data_digitalizacao' => 'datetime',
        'ocr_em' => 'datetime',
        'folhas_declaradas' => 'integer',
        'folhas_lidas' => 'integer',
        'nato_digital' => 'boolean',
        'arquivado_em' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $volume) {
            $volume->folhas_declaradas ??= $volume->folha_final - $volume->folha_inicial + 1;
        });
        static::updating(function (self $volume) {
            if ($volume->getOriginal('status') === 'certificado') {
                throw new RegraArquivistica('Volume certificado é imutável. Corrija o metadado como nova versão ou junte um volume novo.');
            }
        });
        static::deleting(function (self $volume) {
            if ($volume->status === 'certificado') {
                throw new RegraArquivistica('Volume certificado não pode ser apagado.');
            }
        });
    }

    public function dossie(): BelongsTo
    {
        return $this->belongsTo(Dossie::class);
    }

    public function lote(): BelongsTo
    {
        return $this->belongsTo(Lote::class);
    }

    public function pecas(): HasMany
    {
        return $this->hasMany(Peca::class)->orderBy('pagina_inicial');
    }

    public function paginas(): HasMany
    {
        return $this->hasMany(Pagina::class)->orderBy('numero_folha')->orderByRaw("case lado when 'frente' then 0 else 1 end");
    }

    public function versoesMetadados(): HasMany
    {
        return $this->hasMany(MetadadoVersao::class)->orderBy('versao');
    }

    /**
     * Metadados vigentes: as colunas certificadas com a última correção (nova versão) por cima.
     * É o que a API, a exportação e o índice de busca devem mostrar; o registro certificado não muda.
     *
     * @return array<string, mixed> coluna => valor
     */
    public function metadadosVigentes(): array
    {
        $base = [];
        foreach (array_keys(self::METADADOS_DECRETO) as $coluna) {
            $base[$coluna] = $this->getAttribute($coluna);
        }
        $ultima = $this->versoesMetadados()->reorder()->orderByDesc('versao')->first();

        return array_merge($base, array_intersect_key($ultima?->campos ?? [], $base));
    }

    public function certificado(): bool
    {
        return $this->status === 'certificado';
    }

    /** Concluído sem certificação (ainda pode ser certificado depois). */
    public function semCertificacao(): bool
    {
        return $this->status === 'sem_certificacao';
    }

    public function contagemConfere(): bool
    {
        return $this->folhas_lidas === $this->folhas_declaradas;
    }

    /** Diferença de folhas bloqueia a certificação até alguém justificar (seção 10, regra 5). */
    public function contagemLiberada(): bool
    {
        return $this->contagemConfere() || trim((string) $this->justificativa_contagem) !== '';
    }

    /**
     * @param  list<string>  $ignorar  colunas que ainda serão preenchidas na própria certificação (ex.: hash)
     * @return list<string> Rótulos dos metadados do Decreto ainda vazios.
     */
    public function metadadosVazios(array $ignorar = []): array
    {
        $vazios = [];
        foreach (self::METADADOS_DECRETO as $coluna => $rotulo) {
            if (in_array($coluna, $ignorar, true)) {
                continue;
            }
            $valor = $this->getAttribute($coluna);
            if ($valor === null || (is_string($valor) && trim($valor) === '')) {
                $vazios[] = $rotulo;
            }
        }

        return $vazios;
    }
}
