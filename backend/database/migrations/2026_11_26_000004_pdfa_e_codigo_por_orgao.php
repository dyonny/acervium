<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Revisão de arquitetura (Fase 4):
 * - volumes.caminho_pdfa: o PDF/A pesquisável que o OCR gerou; é ele que se certifica (D4),
 *   não o arquivo bruto do scanner (caminho_objeto).
 * - código do dossiê único por órgão, não no sistema inteiro (dois municípios podem ter "PA-0123-2014").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('volumes', function (Blueprint $table) {
            $table->string('caminho_pdfa', 255)->nullable()->after('caminho_objeto');
        });
        Schema::table('dossies', function (Blueprint $table) {
            $table->dropUnique(['codigo']);
            $table->unique(['orgao_id', 'codigo']);
        });
    }

    public function down(): void
    {
        Schema::table('dossies', function (Blueprint $table) {
            $table->dropUnique(['orgao_id', 'codigo']);
            $table->unique('codigo');
        });
        Schema::table('volumes', fn (Blueprint $table) => $table->dropColumn('caminho_pdfa'));
    }
};
