<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Perfil de acesso e, quando houver, a secretaria à qual o usuário está restrito.
     * A regra completa do perfil fica em config/acervium.php e em App\Support\Acesso.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('orgao_id')->nullable()->after('email')->constrained('orgaos')->restrictOnDelete();
            $table->string('perfil', 20)->default('consulta')->after('orgao_id');
            $table->foreignId('fundo_id')->nullable()->after('perfil')->constrained('fundos')->nullOnDelete();
            $table->boolean('ativo')->default(true)->after('fundo_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('orgao_id');
            $table->dropConstrainedForeignId('fundo_id');
            $table->dropColumn(['perfil', 'ativo']);
        });
    }
};
