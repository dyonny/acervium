<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Revisão de segurança: o órgão de cada registro da auditoria passa a entrar no hash da cadeia (trocar ou
 * apagar o órgão de um evento quebra a verificação). Para não invalidar os registros já gravados, o hash ganha
 * versão: os existentes ficam na 1 (sem o órgão), os novos usam a 2 (com o órgão). Coluna nova; o down a remove.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        Schema::withoutForeignKeyConstraints(function () {
            Schema::table('auditoria', function (Blueprint $table) {
                $table->unsignedTinyInteger('versao_hash')->default(1)->after('hash');
            });
        });
    }

    public function down(): void
    {
        Schema::withoutForeignKeyConstraints(function () {
            Schema::table('auditoria', fn (Blueprint $table) => $table->dropColumn('versao_hash'));
        });
    }
};
