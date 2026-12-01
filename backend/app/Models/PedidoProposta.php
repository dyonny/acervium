<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Pedido de proposta vindo do site público. Sem IP (LGPD: só o que a pessoa digitou e o consentimento). */
class PedidoProposta extends Model
{
    /** Tamanho aproximado do arquivo, como aparece no formulário. A chave é o que se grava. */
    public const TAMANHOS = [
        'nao_sei' => 'Não sei ainda',
        'ate_100' => 'Até 100 caixas',
        '100_500' => '100 a 500 caixas',
        '500_2000' => '500 a 2.000 caixas',
        'mais_2000' => 'Mais de 2.000 caixas',
    ];

    public const UFS = ['AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MT', 'MS', 'MG', 'PA', 'PB', 'PR',
        'PE', 'PI', 'RJ', 'RN', 'RS', 'RO', 'RR', 'SC', 'SP', 'SE', 'TO'];

    protected $table = 'pedidos_proposta';

    protected $fillable = ['nome', 'cargo', 'orgao', 'uf', 'email', 'whatsapp', 'tamanho', 'mensagem', 'consentimento_em', 'email_enviado_em'];

    protected function casts(): array
    {
        return ['consentimento_em' => 'datetime', 'email_enviado_em' => 'datetime'];
    }

    public function rotuloTamanho(): string
    {
        return self::TAMANHOS[$this->tamanho] ?? $this->tamanho;
    }
}
