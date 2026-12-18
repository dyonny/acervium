<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Arquivar sem certificar": o volume conclui a digitalização sem a certificação do Decreto 10.278 (status
 * sem_certificacao), com motivo, quem e quando. nato_digital marca o PDF que já nasceu digital (o OCR detecta).
 * Só colunas novas; o down devolve esses volumes a "em_conferencia" e remove as colunas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('volumes', function (Blueprint $table) {
            $table->boolean('nato_digital')->default(false);
            $table->string('motivo_sem_certificacao', 30)->nullable();
            $table->string('observacao_sem_certificacao', 500)->nullable();
            $table->foreignId('arquivado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('arquivado_em')->nullable();
        });
    }

    public function down(): void
    {
        DB::table('volumes')->where('status', 'sem_certificacao')->update(['status' => 'em_conferencia']);
        Schema::table('volumes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('arquivado_por');
            $table->dropColumn(['nato_digital', 'motivo_sem_certificacao', 'observacao_sem_certificacao', 'arquivado_em']);
        });
    }
};
