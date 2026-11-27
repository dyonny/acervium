<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Orgao extends Model
{
    public const TIPOS = ['prefeitura', 'camara', 'autarquia'];

    /** Situação do cliente na plataforma. */
    public const SITUACOES = [
        'implantacao' => 'Em implantação',
        'ativo' => 'Ativo',
        'suspenso' => 'Suspenso',
        'encerramento' => 'Em encerramento',
        'encerrado' => 'Encerrado',
    ];

    public function contratos(): HasMany
    {
        return $this->hasMany(Contrato::class)->orderByDesc('inicio');
    }

    /** Contrato vigente hoje (o mais recente em situação "vigente" cuja vigência ainda não acabou). */
    public function contratoVigente(): ?Contrato
    {
        return $this->contratos()->with(['plano', 'aditivos'])->where('situacao', 'vigente')->get()
            ->first(fn (Contrato $c) => $c->inicio->lte(now()) && $c->fimVigente()->gte(now()->startOfDay()));
    }

    public function contatos(): HasMany
    {
        return $this->hasMany(ContatoCliente::class);
    }

    public function etapas(): HasMany
    {
        return $this->hasMany(EtapaImplantacao::class)->orderBy('ordem');
    }

    public function documentosImplantacao(): HasMany
    {
        return $this->hasMany(DocumentoImplantacao::class)->orderBy('data');
    }

    public function locais(): HasMany
    {
        return $this->hasMany(LocalArmazenamento::class);
    }

    public function medicoes(): HasMany
    {
        return $this->hasMany(MedicaoArmazenamento::class)->orderBy('medido_em');
    }

    public function verificacoes(): HasMany
    {
        return $this->hasMany(VerificacaoIntegridade::class)->orderByDesc('iniciada_em');
    }

    public function usuarios(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function configuracao(): HasOne
    {
        return $this->hasOne(ConfiguracaoOrgao::class);
    }

    public function dossies(): HasMany
    {
        return $this->hasMany(Dossie::class);
    }

    protected $table = 'orgaos';

    protected $guarded = [];

    protected $casts = [
        'demonstracao' => 'boolean',
        'modulos' => 'array',
        'metros_lineares' => 'float',
        'devolvido_em' => 'date',
        'eliminar_dados_ate' => 'date',
    ];

    public function fundos(): HasMany
    {
        return $this->hasMany(Fundo::class);
    }
}
