<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-órgão: cada registro da auditoria guarda o órgão (cliente) a que pertence, para cada cliente ler só a
 * sua trilha. Coluna nova e opcional (registros antigos ficam sem órgão); fora do hash da cadeia, para a
 * verificação dos registros antigos continuar valendo. O down remove só a coluna.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        Schema::withoutForeignKeyConstraints(function () {
            Schema::table('auditoria', function (Blueprint $table) {
                $table->foreignId('orgao_id')->nullable()->after('usuario_id')->constrained('orgaos')->restrictOnDelete();
                $table->index(['orgao_id', 'id']);
            });
        });
    }

    public function down(): void
    {
        Schema::withoutForeignKeyConstraints(function () {
            Schema::table('auditoria', function (Blueprint $table) {
                $table->dropIndex(['orgao_id', 'id']);
                $table->dropConstrainedForeignId('orgao_id');
            });
        });
    }
};
