<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Seções 12 e 13 da especificação (cuidados comerciais e backlog): tudo em tabelas e colunas NOVAS.
 * Nada existente é apagado; o down remove exatamente o que o up criou.
 *
 * - paginas: medidas do controle automático de imagem (item 2) e dHash para duplicatas (item 5).
 * - caixas.posicao e dossies.caixa_id: endereçamento físico e "onde está o original" (item 6).
 * - volumes.retencao_ate: até quando o objeto fica bloqueado contra exclusão (seção 10, regra 7).
 * - amostragens (item 3), congelamentos (item 8), dossie_relacoes (item 9), pedidos_lai e
 *   versoes_tarjadas (item 10), alertas (item 11), estacoes e recebimentos_estacao (item 12),
 *   acoes_propostas (item 14) e pacotes_exportacao (seção 12: exportação e devolução do acervo).
 */
return new class extends Migration
{
    /** No SQLite, PRAGMA foreign_keys só vale fora de transação. */
    public $withinTransaction = false;

    public function up(): void
    {
        Schema::withoutForeignKeyConstraints(fn () => $this->subir());
    }

    private function subir(): void
    {
        Schema::table('paginas', function (Blueprint $table) {
            $table->unsignedSmallInteger('dpi')->nullable()->after('perfil_imagem');
            $table->decimal('inclinacao_graus', 5, 2)->nullable()->after('dpi');
            $table->string('controle_imagem', 12)->nullable()->after('inclinacao_graus'); // ok | alerta | reprovada
            $table->json('controle_motivos')->nullable()->after('controle_imagem');
            $table->char('dhash', 16)->nullable()->after('controle_motivos');
            $table->index('dhash');
        });

        Schema::table('caixas', function (Blueprint $table) {
            $table->string('posicao', 20)->nullable()->after('prateleira');
        });

        Schema::table('dossies', function (Blueprint $table) {
            $table->foreignId('caixa_id')->nullable()->after('classe_id')->constrained('caixas')->nullOnDelete();
        });

        Schema::table('volumes', function (Blueprint $table) {
            $table->date('retencao_ate')->nullable()->after('certificado_em');
        });

        Schema::create('amostragens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lote_id')->constrained('lotes')->restrictOnDelete();
            $table->unsignedInteger('populacao');
            $table->unsignedInteger('tamanho_amostra');
            $table->decimal('confianca', 4, 3);
            $table->decimal('taxa_tolerada', 4, 3);
            $table->string('semente', 64);
            $table->json('sorteados');
            $table->unsignedInteger('erros')->nullable();
            $table->string('resultado', 20)->default('pendente'); // pendente | aceito | conferencia_integral
            $table->foreignId('decidido_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decidido_em')->nullable();
            $table->timestamps();
        });

        Schema::create('congelamentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dossie_id')->constrained('dossies')->restrictOnDelete();
            $table->string('motivo', 255);
            $table->string('referencia', 120)->nullable(); // ex.: número do processo judicial ou da auditoria
            $table->foreignId('aplicado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('aplicado_em');
            $table->string('motivo_liberacao', 255)->nullable();
            $table->foreignId('liberado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('liberado_em')->nullable();
            $table->timestamps();
        });

        Schema::create('dossie_relacoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dossie_id')->constrained('dossies')->restrictOnDelete();
            $table->string('tipo', 20); // fornecedor | servidor | imovel
            $table->string('identificador', 40); // só dígitos/letras, sem pontuação (CNPJ, matrícula, inscrição)
            $table->string('nome', 180);
            $table->timestamps();
            $table->unique(['dossie_id', 'tipo', 'identificador']);
            $table->index(['tipo', 'identificador']);
        });

        Schema::create('pedidos_lai', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orgao_id')->constrained('orgaos')->restrictOnDelete();
            $table->string('protocolo', 30);
            $table->string('solicitante', 180);
            $table->text('descricao');
            $table->date('recebido_em');
            $table->date('prazo_em');
            $table->boolean('prorrogado')->default(false);
            $table->string('motivo_prorrogacao', 255)->nullable();
            $table->string('situacao', 20)->default('aberto'); // aberto | respondido | negado | parcial
            $table->text('resposta')->nullable();
            $table->timestamp('respondido_em')->nullable();
            $table->foreignId('dossie_id')->nullable()->constrained('dossies')->nullOnDelete();
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['orgao_id', 'protocolo']);
        });

        // Versão tarjada (LAI) de um volume: o certificado nunca muda; a tarja é sempre um artefato derivado.
        Schema::create('versoes_tarjadas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('volume_id')->constrained('volumes')->restrictOnDelete();
            $table->foreignId('pedido_lai_id')->nullable()->constrained('pedidos_lai')->nullOnDelete();
            $table->json('ocorrencias'); // [{tipo, folha, lado, quantidade}]
            $table->longText('texto_tarjado');
            $table->char('hash_texto', 64);
            $table->boolean('publicada')->default(false);
            $table->foreignId('gerado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('revisado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('alertas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orgao_id')->constrained('orgaos')->restrictOnDelete();
            $table->string('tipo', 30); // guarda_vencida | guarda_a_vencer | lai_a_vencer | lai_vencido | emprestimo_atrasado
            $table->string('referencia', 80);
            $table->string('mensagem', 255);
            $table->date('vence_em')->nullable();
            $table->timestamp('resolvido_em')->nullable();
            $table->timestamps();
            $table->unique(['orgao_id', 'tipo', 'referencia']);
        });

        Schema::create('estacoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orgao_id')->constrained('orgaos')->restrictOnDelete();
            $table->string('codigo', 40)->unique();
            $table->string('nome', 120);
            $table->text('chave'); // segredo HMAC, cifrado com a APP_KEY (cast "encrypted")
            $table->boolean('ativa')->default(true);
            $table->timestamp('ultimo_contato_em')->nullable();
            $table->timestamps();
        });

        Schema::create('recebimentos_estacao', function (Blueprint $table) {
            $table->id();
            $table->foreignId('estacao_id')->constrained('estacoes')->restrictOnDelete();
            $table->string('id_local', 64); // identificador gerado na estação (idempotência)
            $table->string('lote_codigo', 20)->nullable();
            $table->string('arquivo', 180);
            $table->char('sha256', 64);
            $table->unsignedInteger('bytes');
            $table->unsignedInteger('paginas')->nullable();
            $table->string('caminho', 255);
            $table->timestamp('capturado_em');
            $table->timestamps();
            $table->unique(['estacao_id', 'id_local']);
        });

        // Assistente de IA (item 14): propõe, um servidor aprova; nada é executado sem aprovação.
        Schema::create('acoes_propostas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orgao_id')->constrained('orgaos')->restrictOnDelete();
            $table->string('acao', 40);
            $table->string('alvo', 80);
            $table->json('parametros')->nullable();
            $table->string('justificativa', 500);
            $table->string('origem', 40); // nome do provedor do assistente
            $table->string('situacao', 20)->default('pendente'); // pendente | executada | recusada | falhou
            $table->foreignId('solicitada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decidida_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decidida_em')->nullable();
            $table->json('resultado')->nullable();
            $table->timestamps();
        });

        Schema::create('pacotes_exportacao', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orgao_id')->constrained('orgaos')->restrictOnDelete();
            $table->string('finalidade', 20); // exportacao | devolucao
            $table->string('caminho', 255);
            $table->char('hash_manifesto', 64);
            $table->unsignedInteger('dossies');
            $table->unsignedInteger('volumes');
            $table->unsignedBigInteger('bytes');
            $table->foreignId('gerado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::withoutForeignKeyConstraints(fn () => $this->descer());
    }

    private function descer(): void
    {
        foreach (['pacotes_exportacao', 'acoes_propostas', 'recebimentos_estacao', 'estacoes', 'alertas', 'versoes_tarjadas',
            'pedidos_lai', 'dossie_relacoes', 'congelamentos', 'amostragens'] as $tabela) {
            Schema::dropIfExists($tabela);
        }
        Schema::table('volumes', fn (Blueprint $table) => $table->dropColumn('retencao_ate'));
        Schema::table('dossies', fn (Blueprint $table) => $table->dropConstrainedForeignId('caixa_id'));
        Schema::table('caixas', fn (Blueprint $table) => $table->dropColumn('posicao'));
        Schema::table('paginas', function (Blueprint $table) {
            $table->dropIndex(['dhash']);
            $table->dropColumn(['dpi', 'inclinacao_graus', 'controle_imagem', 'controle_motivos', 'dhash']);
        });
    }
};
