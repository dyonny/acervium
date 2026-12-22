<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Páginas da versão assinada: o total do PDF gerado e quantas são da folha de assinaturas. O leitor usa os dois
 * números para mostrar a folha de assinaturas na navegação de folhas. Nulos nas assinaturas anteriores a esta
 * migração (o leitor supõe 1 página de folha no fim).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assinaturas_volume', function (Blueprint $table) {
            $table->unsignedSmallInteger('paginas_pdf')->nullable()->after('hash_pdf');
            $table->unsignedSmallInteger('paginas_folha')->nullable()->after('paginas_pdf');
        });
    }

    public function down(): void
    {
        Schema::table('assinaturas_volume', function (Blueprint $table) {
            $table->dropColumn(['paginas_pdf', 'paginas_folha']);
        });
    }
};
