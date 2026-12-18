<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fila de captura (Digitalização): o PDF entra primeiro, o OCR lê, o sistema sugere os campos e só na
 * conferência nascem o dossiê e o volume. Assim o operador escaneia sem preencher nada antes.
 * Tabela nova; o down a remove (os volumes criados na conferência continuam, com o PDF e o texto).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('capturas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orgao_id')->constrained('orgaos')->restrictOnDelete();
            $table->foreignId('enviado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('arquivo', 180); // nome original, só para exibir
            $table->string('caminho', 255); // entrada/web/<órgão>/<sha256>.pdf no disco local
            $table->char('sha256', 64);
            $table->unsignedBigInteger('bytes');
            // "O que o lote herda", escolhido no envio (opcional).
            $table->foreignId('fundo_id')->nullable()->constrained('fundos')->nullOnDelete();
            $table->foreignId('classe_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->unsignedSmallInteger('ano')->nullable();
            $table->string('status', 20)->default('na_fila'); // na_fila | ocr_falhou | para_conferir | conferido | descartado
            $table->string('erro', 500)->nullable();
            $table->unsignedInteger('paginas')->nullable();
            $table->string('caminho_pdfa', 255)->nullable();
            $table->string('ocr_motor', 120)->nullable();
            $table->timestamp('ocr_em')->nullable();
            $table->longText('texto_paginas')->nullable(); // JSON: [{ordem, texto, confianca}]
            $table->json('sugestoes')->nullable(); // campo => {valor, nivel, fonte}
            $table->foreignId('volume_id')->nullable()->constrained('volumes')->nullOnDelete();
            $table->foreignId('conferido_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('conferido_em')->nullable();
            $table->timestamps();
            $table->unique(['orgao_id', 'sha256']);
            $table->index(['orgao_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('capturas');
    }
};
