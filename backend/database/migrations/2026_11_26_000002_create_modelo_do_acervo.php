<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Acervo permanente (especificação, seção 4; decisões D3 e D4):
 * Órgão → Secretaria (fundo) → Série (classe) → Dossiê → Volume → Peça → Página.
 * O volume é o nível certificado (1 PDF/A) e guarda os 13 metadados do Decreto 10.278 (Anexo II).
 * As tabelas antigas (series, documentos) continuam existindo; nada é apagado aqui.
 */
return new class extends Migration
{
    /** No SQLite, PRAGMA foreign_keys só vale fora de transação (ver withoutForeignKeyConstraints abaixo). */
    public $withinTransaction = false;

    public function up(): void
    {
        Schema::withoutForeignKeyConstraints(fn () => $this->subir());
    }

    private function subir(): void
    {
        Schema::table('orgaos', function (Blueprint $table) {
            $table->string('tipo', 20)->default('prefeitura')->after('sigla'); // prefeitura | camara | autarquia
            $table->string('cnpj', 18)->nullable()->after('tipo');
            $table->string('municipio', 120)->nullable()->after('cnpj');
        });

        Schema::table('fundos', function (Blueprint $table) {
            $table->boolean('ativa')->default(true)->after('nome_curto');
        });

        // Plano de classificação e tabela de temporalidade. orgao_id nulo = modelo base (CONARQ, atividades-meio).
        Schema::create('classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orgao_id')->nullable()->constrained('orgaos')->restrictOnDelete();
            $table->string('codigo', 20);
            $table->string('nome', 160);
            $table->foreignId('pai_id')->nullable()->constrained('classes')->restrictOnDelete();
            $table->unsignedSmallInteger('prazo_corrente_anos')->nullable();
            $table->unsignedSmallInteger('prazo_intermediario_anos')->nullable();
            $table->string('evento_contagem', 120)->nullable();
            $table->string('prazo_descricao', 120)->nullable();
            $table->string('destinacao', 20); // eliminacao | guarda_permanente
            $table->boolean('valor_historico')->default(false);
            $table->timestamps();
            $table->unique(['orgao_id', 'codigo']);
        });

        Schema::table('tipos_documentais', function (Blueprint $table) {
            $table->foreignId('classe_id')->nullable()->after('nome')->constrained('classes')->nullOnDelete();
            $table->json('campos_obrigatorios')->nullable()->after('destinacao');
            $table->string('perfil_digitalizacao', 20)->default('txt-pb')->after('campos_obrigatorios');
        });

        Schema::table('lotes', function (Blueprint $table) {
            $table->foreign('classe_id')->references('id')->on('classes')->nullOnDelete();
        });

        Schema::create('dossies', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 30)->unique(); // identificador público, ex.: PA-0123-2014
            $table->foreignId('orgao_id')->constrained('orgaos')->restrictOnDelete();
            $table->foreignId('fundo_id')->constrained('fundos')->restrictOnDelete();
            $table->foreignId('classe_id')->constrained('classes')->restrictOnDelete();
            $table->string('natureza', 20); // processo | documento_avulso
            $table->string('numero', 30)->nullable();
            $table->unsignedSmallInteger('ano');
            $table->string('interessado', 180)->nullable();
            $table->string('assunto', 255);
            $table->enum('sigilo', ['publico', 'restrito', 'sigiloso']);
            $table->boolean('contem_dado_pessoal')->default(false);
            $table->boolean('contem_dado_saude')->default(false);
            $table->boolean('legal_hold')->default(false);
            $table->timestamps();
            $table->index(['fundo_id', 'sigilo']);
        });

        Schema::table('emprestimos_originais', function (Blueprint $table) {
            $table->foreign('dossie_id')->references('id')->on('dossies')->restrictOnDelete();
        });

        Schema::create('volumes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dossie_id')->constrained('dossies')->restrictOnDelete();
            $table->unsignedSmallInteger('numero_volume');
            $table->unsignedInteger('folha_inicial');
            $table->unsignedInteger('folha_final');
            $table->unsignedInteger('folhas_declaradas');
            $table->unsignedInteger('folhas_lidas')->default(0);
            $table->text('justificativa_contagem')->nullable();
            $table->foreignId('justificado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('lote_id')->nullable()->constrained('lotes')->nullOnDelete();
            $table->string('caminho_objeto', 255)->nullable();
            $table->char('hash_sha256', 64)->nullable();
            $table->json('assinatura_info')->nullable();
            $table->timestamp('carimbo_tempo')->nullable();
            $table->string('status', 20)->default('capturado'); // capturado | em_conferencia | certificado | bloqueado
            $table->timestamp('certificado_em')->nullable();
            // Decreto 10.278, Anexo II (o hash é hash_sha256).
            $table->string('meta_assunto', 255)->nullable();
            $table->string('meta_autor', 180)->nullable();
            $table->timestamp('meta_data_digitalizacao')->nullable();
            $table->string('meta_local_digitalizacao', 180)->nullable();
            $table->string('meta_identificador', 60)->nullable();
            $table->string('meta_responsavel_digitalizacao', 120)->nullable();
            $table->string('meta_titulo', 255)->nullable();
            $table->string('meta_tipo_documental', 120)->nullable();
            $table->string('meta_classe', 160)->nullable();
            $table->string('meta_data_producao_original', 30)->nullable();
            $table->string('meta_destinacao_prevista', 40)->nullable();
            $table->string('meta_genero', 60)->nullable();
            $table->string('meta_prazo_guarda', 120)->nullable();
            // Como o texto foi gerado (seção 8).
            $table->string('ocr_motor', 120)->nullable();
            $table->string('ocr_idioma', 20)->nullable();
            $table->timestamp('ocr_em')->nullable();
            $table->timestamps();
            $table->unique(['dossie_id', 'numero_volume']);
        });

        Schema::create('pecas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('volume_id')->constrained('volumes')->restrictOnDelete();
            $table->foreignId('tipo_documental_id')->nullable()->constrained('tipos_documentais')->nullOnDelete();
            $table->string('titulo', 255);
            $table->date('data_documento')->nullable();
            $table->unsignedInteger('pagina_inicial');
            $table->unsignedInteger('pagina_final');
            $table->json('campos')->nullable();
            $table->string('origem', 20); // separador | ia_confirmada | manual
            $table->timestamps();
        });

        Schema::create('paginas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('volume_id')->constrained('volumes')->restrictOnDelete();
            $table->unsignedInteger('ordem_no_pdf')->nullable(); // nulo para verso em branco (sem imagem)
            $table->unsignedInteger('numero_folha');
            $table->string('lado', 6); // frente | verso
            $table->boolean('verso_em_branco')->default(false);
            $table->longText('texto_ocr')->nullable();
            $table->decimal('confianca_ocr', 5, 4)->nullable();
            $table->string('perfil_imagem', 20)->nullable();
            $table->timestamps();
            $table->unique(['volume_id', 'numero_folha', 'lado']);
        });

        Schema::create('juntadas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dossie_id')->constrained('dossies')->restrictOnDelete();
            $table->foreignId('volume_novo_id')->constrained('volumes')->restrictOnDelete();
            $table->string('motivo', 255);
            $table->date('data');
            $table->foreignId('usuario_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Correção de metadado de volume certificado = nova versão; a anterior fica preservada com o motivo.
        Schema::create('metadado_versoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('volume_id')->constrained('volumes')->restrictOnDelete();
            $table->unsignedInteger('versao');
            $table->json('campos');
            $table->string('motivo', 255);
            $table->foreignId('usuario_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('criado_em');
            $table->unique(['volume_id', 'versao']);
        });
    }

    public function down(): void
    {
        // No SQLite, remover coluna recria a tabela; as chaves das tabelas antigas não podem barrar isso.
        Schema::withoutForeignKeyConstraints(fn () => $this->descer());
    }

    private function descer(): void
    {
        Schema::dropIfExists('metadado_versoes');
        Schema::dropIfExists('juntadas');
        Schema::dropIfExists('paginas');
        Schema::dropIfExists('pecas');
        Schema::dropIfExists('volumes');
        Schema::table('emprestimos_originais', fn (Blueprint $table) => $table->dropForeign(['dossie_id']));
        Schema::dropIfExists('dossies');
        Schema::table('lotes', fn (Blueprint $table) => $table->dropForeign(['classe_id']));
        Schema::table('tipos_documentais', function (Blueprint $table) {
            $table->dropConstrainedForeignId('classe_id');
            $table->dropColumn(['campos_obrigatorios', 'perfil_digitalizacao']);
        });
        Schema::dropIfExists('classes');
        Schema::table('fundos', fn (Blueprint $table) => $table->dropColumn('ativa'));
        Schema::table('orgaos', fn (Blueprint $table) => $table->dropColumn(['tipo', 'cnpj', 'municipio']));
    }
};
