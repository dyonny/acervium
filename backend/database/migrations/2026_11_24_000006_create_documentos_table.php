<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Documento do acervo. O identificador público é o código (ex.: ROS-G8Q2-5D6K),
     * nunca o id sequencial, para não permitir enumeração.
     */
    public function up(): void
    {
        Schema::create('documentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orgao_id')->constrained('orgaos')->restrictOnDelete();
            $table->foreignId('fundo_id')->constrained('fundos')->restrictOnDelete();
            $table->foreignId('serie_id')->constrained('series')->restrictOnDelete();
            $table->foreignId('caixa_id')->nullable()->constrained('caixas')->nullOnDelete();
            $table->foreignId('tipo_documental_id')->constrained('tipos_documentais')->restrictOnDelete();
            $table->string('codigo', 16)->unique();
            $table->string('titulo', 255);
            $table->unsignedSmallInteger('ano');
            $table->unsignedSmallInteger('paginas')->default(1);
            $table->enum('nivel_acesso', ['publico', 'restrito', 'sigiloso']);
            $table->boolean('contem_dados_pessoais')->default(false);
            $table->enum('situacao', ['capturado', 'conferido', 'certificado'])->default('certificado');
            $table->char('hash_sha256', 64)->nullable();
            $table->timestamps();

            $table->index(['fundo_id', 'nivel_acesso']);
            $table->index('ano');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documentos');
    }
};
