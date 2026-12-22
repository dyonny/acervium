<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cancelamento de assinatura por toque: a assinatura nunca é apagada; fica marcada como cancelada, com quem
 * cancelou, quando e o motivo. Quem cancelou a própria assinatura pode assinar de novo: a regra "uma por pessoa"
 * passa a valer só para assinaturas ativas (conferida no serviço), por isso o índice único vira índice comum.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assinaturas_volume', function (Blueprint $table) {
            $table->timestamp('cancelada_em')->nullable()->after('assinado_em');
            $table->foreignId('cancelada_por')->nullable()->after('cancelada_em')->constrained('users')->restrictOnDelete();
            $table->string('motivo_cancelamento', 500)->nullable()->after('cancelada_por');
            // Índice comum antes de tirar o único: a chave estrangeira de volume_id nunca fica sem índice.
            $table->index(['volume_id', 'usuario_id'], 'assinaturas_volume_volume_usuario_index');
        });
        Schema::table('assinaturas_volume', function (Blueprint $table) {
            $table->dropUnique(['volume_id', 'usuario_id']);
        });
    }

    public function down(): void
    {
        Schema::table('assinaturas_volume', function (Blueprint $table) {
            $table->unique(['volume_id', 'usuario_id']);
        });
        Schema::table('assinaturas_volume', function (Blueprint $table) {
            $table->dropIndex('assinaturas_volume_volume_usuario_index');
            $table->dropConstrainedForeignId('cancelada_por');
            $table->dropColumn(['cancelada_em', 'motivo_cancelamento']);
        });
    }
};
