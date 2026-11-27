<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Painel da plataforma: cada órgão é um cliente, com cadastro, contrato e plano, módulos, contatos, implantação,
 * preservação digital (locais de armazenamento, medição de uso, verificação de integridade) e encerramento.
 * Só tabelas e colunas novas; o down remove exatamente o que o up criou. Nada existente é apagado.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        Schema::withoutForeignKeyConstraints(fn () => $this->subir());
    }

    private function subir(): void
    {
        Schema::table('orgaos', function (Blueprint $table) {
            $table->string('nome_curto', 80)->nullable()->after('nome');
            $table->char('codigo_ibge', 7)->nullable()->after('municipio');
            $table->string('endereco_acesso', 120)->nullable()->after('codigo_ibge'); // ex.: rosario.acervium.com.br (futuro)
            $table->string('situacao', 20)->default('ativo')->after('endereco_acesso'); // implantacao | ativo | suspenso | encerramento | encerrado
            $table->json('modulos')->nullable()->after('situacao'); // exceções ao plano: {"assistente": false}
            $table->unsignedInteger('caixas_estimadas')->nullable();
            $table->decimal('metros_lineares', 8, 2)->nullable();
            $table->unsignedBigInteger('paginas_estimadas')->nullable();
            $table->date('devolvido_em')->nullable();
            $table->date('eliminar_dados_ate')->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->text('totp_secret')->nullable()->after('password'); // segundo fator da equipe da plataforma (cifrado)
        });

        Schema::create('planos', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 30)->unique();
            $table->string('nome', 80);
            $table->string('descricao', 255)->nullable();
            $table->json('modulos');
            $table->unsignedInteger('franquia_paginas_mes');
            $table->unsignedInteger('armazenamento_gb');
            $table->unsignedInteger('usuarios');
            $table->unsignedInteger('estacoes');
            $table->decimal('sla_disponibilidade', 5, 2);
            $table->unsignedSmallInteger('sla_atendimento_horas');
            $table->boolean('ativo')->default(true);
            $table->timestamps();
        });

        Schema::create('contratos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orgao_id')->constrained('orgaos')->restrictOnDelete();
            $table->foreignId('plano_id')->constrained('planos')->restrictOnDelete();
            $table->string('numero', 40);
            $table->string('processo_licitatorio', 60)->nullable();
            $table->string('modalidade', 60)->nullable();
            $table->date('inicio');
            $table->date('fim');
            $table->string('forma_cobranca', 20); // pagina | mensal | mista
            $table->decimal('valor_pagina', 10, 4)->nullable();
            $table->decimal('valor_mensal', 12, 2)->nullable();
            // Franquias próprias deste contrato; nulas = as do plano.
            $table->unsignedInteger('franquia_paginas_mes')->nullable();
            $table->unsignedInteger('armazenamento_gb')->nullable();
            $table->unsignedInteger('usuarios')->nullable();
            $table->unsignedInteger('estacoes')->nullable();
            $table->string('situacao', 20)->default('vigente'); // vigente | encerrado | suspenso
            $table->text('observacoes')->nullable();
            $table->timestamps();
        });

        Schema::create('aditivos_contrato', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contrato_id')->constrained('contratos')->restrictOnDelete();
            $table->string('numero', 40);
            $table->string('objeto', 255);
            $table->date('nova_data_fim')->nullable();
            $table->date('assinado_em');
            $table->timestamps();
        });

        Schema::create('contatos_cliente', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orgao_id')->constrained('orgaos')->restrictOnDelete();
            $table->string('papel', 30); // gestor_contrato | fiscal_contrato | encarregado_dados | responsavel_tecnico | presidente_cpad
            $table->string('nome', 120);
            $table->string('email', 190)->nullable();
            $table->string('telefone', 30)->nullable();
            $table->timestamps();
            $table->unique(['orgao_id', 'papel']);
        });

        Schema::create('etapas_implantacao', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orgao_id')->constrained('orgaos')->restrictOnDelete();
            $table->unsignedTinyInteger('ordem');
            $table->string('codigo', 30);
            $table->string('nome', 120);
            $table->date('previsto_em')->nullable();
            $table->date('realizado_em')->nullable();
            $table->string('responsavel', 120)->nullable();
            $table->string('observacao', 255)->nullable();
            $table->timestamps();
            $table->unique(['orgao_id', 'codigo']);
        });

        Schema::create('documentos_implantacao', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orgao_id')->constrained('orgaos')->restrictOnDelete();
            $table->string('tipo', 30); // portaria_cpad | termo_referencia | tabela_temporalidade | ata_aceite | outro
            $table->string('descricao', 255);
            $table->string('numero', 60)->nullable();
            $table->date('data')->nullable();
            $table->timestamps();
        });

        Schema::create('locais_armazenamento', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orgao_id')->constrained('orgaos')->restrictOnDelete();
            $table->string('papel', 20); // principal | replica | fria
            $table->string('provedor', 80);
            $table->string('regiao', 60);
            $table->string('endereco', 190)->nullable(); // bucket ou caminho; nunca credencial
            $table->boolean('bloqueio_exclusao')->default(false);
            $table->unsignedInteger('capacidade_gb')->nullable();
            $table->string('situacao', 20)->default('ok'); // ok | alerta | indisponivel
            $table->timestamp('ultimo_backup_em')->nullable();
            $table->timestamp('ultimo_teste_restauracao_em')->nullable();
            $table->timestamps();
            $table->unique(['orgao_id', 'papel']);
        });

        Schema::create('medicoes_armazenamento', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orgao_id')->constrained('orgaos')->restrictOnDelete();
            $table->timestamp('medido_em');
            $table->unsignedBigInteger('bytes');
            $table->unsignedInteger('arquivos');
            $table->timestamps();
            $table->index(['orgao_id', 'medido_em']);
        });

        Schema::create('verificacoes_integridade', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orgao_id')->constrained('orgaos')->restrictOnDelete();
            $table->timestamp('iniciada_em');
            $table->timestamp('concluida_em')->nullable();
            $table->unsignedInteger('conferidos')->default(0);
            $table->unsignedInteger('falhas')->default(0);
            $table->unsignedInteger('ausentes')->default(0);
            $table->json('detalhes')->nullable();
            $table->timestamps();
            $table->index(['orgao_id', 'iniciada_em']);
        });
    }

    public function down(): void
    {
        Schema::withoutForeignKeyConstraints(fn () => $this->descer());
    }

    private function descer(): void
    {
        foreach (['verificacoes_integridade', 'medicoes_armazenamento', 'locais_armazenamento', 'documentos_implantacao',
            'etapas_implantacao', 'contatos_cliente', 'aditivos_contrato', 'contratos', 'planos'] as $tabela) {
            Schema::dropIfExists($tabela);
        }
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('totp_secret'));
        Schema::table('orgaos', fn (Blueprint $table) => $table->dropColumn([
            'nome_curto', 'codigo_ibge', 'endereco_acesso', 'situacao', 'modulos', 'caixas_estimadas', 'metros_lineares',
            'paginas_estimadas', 'devolvido_em', 'eliminar_dados_ate',
        ]));
    }
};
