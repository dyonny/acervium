<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Unidades de TRABALHO (especificação, seção 4; decisão D3): caixa e lote não são níveis do acervo.
 * A caixa deixa de depender de uma série (passa a ser só o lugar físico do papel) e ganha QR,
 * secretaria e situação. Nada existente é apagado; o down desfaz exatamente o que o up fez.
 */
return new class extends Migration
{
    /** No SQLite, PRAGMA foreign_keys só vale fora de transação (ver withoutForeignKeyConstraints abaixo). */
    public $withinTransaction = false;

    public function up(): void
    {
        // No SQLite, mudar coluna recria a tabela; as chaves das tabelas antigas não podem barrar isso.
        Schema::withoutForeignKeyConstraints(fn () => $this->subir());
    }

    private function subir(): void
    {
        Schema::table('caixas', function (Blueprint $table) {
            $table->foreignId('serie_id')->nullable()->change();
            $table->foreignId('orgao_id')->nullable()->after('id')->constrained('orgaos')->restrictOnDelete();
            $table->foreignId('fundo_id')->nullable()->after('orgao_id')->constrained('fundos')->restrictOnDelete();
            $table->string('codigo_qr', 60)->nullable()->unique()->after('codigo');
            $table->string('situacao', 30)->default('no_arquivo')->after('prateleira');
        });

        Schema::create('movimentacoes_caixa', function (Blueprint $table) {
            $table->id();
            $table->foreignId('caixa_id')->constrained('caixas')->restrictOnDelete();
            $table->string('tipo', 30); // saida_para_digitalizacao | retorno_ao_arquivo | envio_para_avaliacao
            $table->foreignId('usuario_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('observacao', 255)->nullable();
            $table->timestamp('ocorrido_em');
            $table->timestamps();
        });

        Schema::create('lotes', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 20)->unique();
            $table->foreignId('caixa_id')->nullable()->constrained('caixas')->restrictOnDelete();
            $table->foreignId('operador_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('estacao', 80)->nullable();
            // Escolhido na abertura e imutável depois (ver App\Models\Lote).
            $table->string('modo_separacao', 20); // separadores | ia
            $table->foreignId('fundo_id')->constrained('fundos')->restrictOnDelete();
            $table->unsignedBigInteger('classe_id')->nullable(); // FK criada na migração do acervo
            $table->unsignedSmallInteger('ano_inicial');
            $table->unsignedSmallInteger('ano_final');
            $table->string('status', 30)->default('preparacao');
            $table->unsignedInteger('paginas')->default(0);
            $table->timestamp('aberto_em')->nullable();
            $table->timestamp('encerrado_em')->nullable();
            $table->timestamps();
        });

        Schema::create('emprestimos_originais', function (Blueprint $table) {
            $table->id();
            $table->foreignId('caixa_id')->nullable()->constrained('caixas')->restrictOnDelete();
            $table->unsignedBigInteger('dossie_id')->nullable(); // FK criada na migração do acervo
            $table->string('retirado_por', 120);
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('retirado_em');
            $table->date('devolucao_prevista')->nullable();
            $table->timestamp('devolvido_em')->nullable();
            $table->string('observacao', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::withoutForeignKeyConstraints(fn () => $this->descer());
    }

    private function descer(): void
    {
        // O esquema antigo exige série em toda caixa. Caixa criada sem série não é apagada para caber nele:
        // o rollback para aqui e pede que alguém ligue a caixa a uma série antes (regra 1.4: nada se apaga).
        $semSerie = \Illuminate\Support\Facades\DB::table('caixas')->whereNull('serie_id')->count();
        if ($semSerie > 0) {
            throw new \RuntimeException("Há {$semSerie} caixa(s) sem série. Ligue cada uma a uma série antes de desfazer esta migração; nada foi apagado.");
        }

        Schema::dropIfExists('emprestimos_originais');
        Schema::dropIfExists('lotes');
        Schema::dropIfExists('movimentacoes_caixa');

        Schema::table('caixas', function (Blueprint $table) {
            $table->dropConstrainedForeignId('fundo_id');
            $table->dropConstrainedForeignId('orgao_id');
            $table->dropUnique(['codigo_qr']);
            $table->dropColumn(['codigo_qr', 'situacao']);
        });
        Schema::table('caixas', function (Blueprint $table) {
            $table->foreignId('serie_id')->nullable(false)->change();
        });
    }
};
