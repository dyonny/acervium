<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Índices para as consultas mais frequentes: a trilha por período (auditoria),
     * a listagem de documentos por caixa e por tipo e ano. Os índices existentes não são removidos.
     */
    public function up(): void
    {
        Schema::table('auditoria', function (Blueprint $table) {
            $table->index('registrado_em');
        });

        Schema::table('documentos', function (Blueprint $table) {
            $table->index('caixa_id');
            $table->index(['tipo_documental_id', 'ano']);
        });
    }

    public function down(): void
    {
        Schema::table('documentos', function (Blueprint $table) {
            $table->dropIndex(['tipo_documental_id', 'ano']);
            $table->dropIndex(['caixa_id']);
        });

        Schema::table('auditoria', function (Blueprint $table) {
            $table->dropIndex(['registrado_em']);
        });
    }
};
