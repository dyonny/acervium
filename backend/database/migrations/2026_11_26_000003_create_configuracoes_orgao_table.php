<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Configuração por órgão (especificação, seção 3; decisões D1 e D2).
 * organization_model = folders | metadata | hybrid, padrão hybrid. Trocar o modelo não move arquivo.
 * Módulos de IA desligados por padrão; sigilosos e saúde nunca saem do servidor (regra fixa, não configurável).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('configuracoes_orgao', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orgao_id')->unique()->constrained('orgaos')->restrictOnDelete();
            $table->string('organization_model', 10)->default('hybrid');
            $table->json('ordem_pastas')->nullable();
            $table->string('modo_separacao_padrao', 20)->default('separadores');
            $table->decimal('limite_confianca', 3, 2)->default(0.85);
            $table->unsignedSmallInteger('ocr_paralelo')->default(4);
            $table->json('modulos_ia')->nullable();
            $table->json('nunca_sai')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('configuracoes_orgao');
    }
};
