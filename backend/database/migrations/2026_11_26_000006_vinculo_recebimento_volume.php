<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Seção 13, item 12: o arquivo que chegou da estação é ligado ao volume que ele digitaliza, e daí segue
 * para o OCR. Só colunas novas; o down remove exatamente o que o up criou.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        Schema::withoutForeignKeyConstraints(function () {
            Schema::table('recebimentos_estacao', function (Blueprint $table) {
                $table->foreignId('volume_id')->nullable()->after('caminho')->constrained('volumes')->restrictOnDelete();
                $table->foreignId('vinculado_por')->nullable()->after('volume_id')->constrained('users')->nullOnDelete();
                $table->timestamp('vinculado_em')->nullable()->after('vinculado_por');
                $table->unique('volume_id');
            });
        });
    }

    public function down(): void
    {
        Schema::withoutForeignKeyConstraints(function () {
            Schema::table('recebimentos_estacao', function (Blueprint $table) {
                $table->dropUnique(['volume_id']);
                $table->dropConstrainedForeignId('vinculado_por');
                $table->dropConstrainedForeignId('volume_id');
                $table->dropColumn('vinculado_em');
            });
        });
    }
};
