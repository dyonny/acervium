<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Assinatura por toque (assinatura eletrônica, Lei 14.063/2020): quem assinou, quando, de onde, o hash do PDF
 * assinado e a versão nova gerada (o PDF do volume mais a folha de assinaturas). O PDF original do volume não muda.
 * Cada linha é imutável; o código abre a página pública de verificação (QR da folha de assinaturas).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assinaturas_volume', function (Blueprint $table) {
            $table->id();
            $table->foreignId('volume_id')->constrained('volumes')->restrictOnDelete();
            $table->foreignId('orgao_id')->constrained('orgaos')->restrictOnDelete();
            $table->foreignId('usuario_id')->constrained('users')->restrictOnDelete();
            $table->string('nome', 180);
            $table->string('papel', 120);
            $table->string('codigo', 40)->unique();
            $table->string('caminho_imagem', 255);
            $table->char('hash_base', 64);
            $table->string('caminho_pdf', 255);
            $table->char('hash_pdf', 64);
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('assinado_em');
            $table->timestamps();

            $table->unique(['volume_id', 'usuario_id']);
            $table->index(['volume_id', 'assinado_em']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assinaturas_volume');
    }
};
