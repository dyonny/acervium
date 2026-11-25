<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tipo documental com o padrão de acesso sugerido. O nível efetivo de cada
     * documento é gravado nele e não é recalculado a partir daqui.
     */
    public function up(): void
    {
        Schema::create('tipos_documentais', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 4)->unique();
            $table->string('nome', 120);
            $table->string('cor', 9);
            $table->string('classificacao', 120);
            $table->enum('nivel_acesso_padrao', ['publico', 'restrito', 'sigiloso']);
            $table->boolean('contem_dados_pessoais')->default(false);
            $table->string('temporalidade', 120);
            $table->string('destinacao', 60);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tipos_documentais');
    }
};
