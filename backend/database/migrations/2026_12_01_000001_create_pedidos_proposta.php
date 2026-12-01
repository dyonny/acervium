<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pedidos de proposta enviados pelo site público (formulário "Vamos medir o acervo do seu município").
 * LGPD: guarda só o que a pessoa digitou e quando consentiu. O IP não é gravado (fica só, como hash, na
 * chave temporária do limite de envios). Tabela nova; o down a remove sem tocar em nenhuma outra.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pedidos_proposta', function (Blueprint $table) {
            $table->id();
            $table->string('nome', 120);
            $table->string('cargo', 120)->nullable();
            $table->string('orgao', 160);
            $table->char('uf', 2)->nullable();
            $table->string('email', 190);
            $table->string('whatsapp', 30)->nullable();
            $table->string('tamanho', 20);
            $table->text('mensagem')->nullable();
            // dateTime, não timestamp: no MariaDB antigo (explicit_defaults_for_timestamp desligado) a primeira coluna
            // timestamp NOT NULL ganha ON UPDATE CURRENT_TIMESTAMP e a data do consentimento seria reescrita.
            $table->dateTime('consentimento_em');
            $table->dateTime('email_enviado_em')->nullable();
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pedidos_proposta');
    }
};
