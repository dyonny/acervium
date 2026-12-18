<?php

use App\Support\ClienteDoEndereco;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Endereço próprio do cliente (orgaos.endereco_acesso) passa a identificar o órgão no login: precisa ser único.
 * Antes do índice, normaliza o que já existe (minúsculas, sem esquema nem barra; vazio vira null).
 * O down só remove o índice; os valores normalizados ficam (são o mesmo endereço).
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('orgaos')->whereNotNull('endereco_acesso')->get(['id', 'endereco_acesso']) as $linha) {
            DB::table('orgaos')->where('id', $linha->id)->update(['endereco_acesso' => ClienteDoEndereco::normalizar($linha->endereco_acesso)]);
        }

        Schema::table('orgaos', function (Blueprint $table) {
            $table->unique('endereco_acesso', 'orgaos_endereco_acesso_unico');
        });
    }

    public function down(): void
    {
        Schema::table('orgaos', fn (Blueprint $table) => $table->dropUnique('orgaos_endereco_acesso_unico'));
    }
};
