<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Trilha de auditoria encadeada: cada registro guarda o hash do anterior,
     * então qualquer alteração ou remoção quebra a cadeia (ver Auditoria::verificarCadeia).
     */
    public function up(): void
    {
        Schema::create('auditoria', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('acao', 60);
            $table->string('alvo', 120)->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->json('detalhes')->nullable();
            $table->char('hash_anterior', 64)->nullable();
            $table->char('hash', 64);
            $table->timestamp('registrado_em');

            $table->index('acao');
            $table->index('usuario_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auditoria');
    }
};
