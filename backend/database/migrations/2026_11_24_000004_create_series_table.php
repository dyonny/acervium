<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('series', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fundo_id')->constrained('fundos')->cascadeOnDelete();
            $table->foreignId('tipo_documental_id')->constrained('tipos_documentais')->restrictOnDelete();
            $table->string('codigo_classe', 40);
            $table->timestamps();

            $table->unique(['fundo_id', 'tipo_documental_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('series');
    }
};
