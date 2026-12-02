<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Segundo fator dos usuários das prefeituras: códigos de recuperação (para quem perdeu o celular). Guarda só os
 * hashes dos códigos, nunca o código em si; cada um vale uma vez. Coluna nova; o down a remove.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('codigos_recuperacao')->nullable()->after('totp_secret');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('codigos_recuperacao'));
    }
};
