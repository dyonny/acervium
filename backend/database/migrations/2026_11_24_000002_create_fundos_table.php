<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Fundo = secretaria produtora (nível mais alto da hierarquia do acervo). */
    public function up(): void
    {
        Schema::create('fundos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orgao_id')->constrained('orgaos')->cascadeOnDelete();
            $table->string('nome', 180);
            $table->string('sigla', 12);
            $table->string('nome_curto', 80);
            $table->timestamps();

            $table->unique(['orgao_id', 'sigla']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fundos');
    }
};
