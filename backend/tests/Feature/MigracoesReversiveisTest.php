<?php

namespace Tests\Feature;

use App\Models\Documento;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\AcervoDeDemonstracao;
use Tests\TestCase;

/**
 * Regra 1.4 da especificação: migrações reversíveis, com o down funcionando, e nada antigo apagado.
 * Usa DatabaseMigrations (sem transação em volta do teste): no SQLite, desligar as chaves estrangeiras
 * para recriar tabelas só funciona fora de transação.
 */
class MigracoesReversiveisTest extends TestCase
{
    use AcervoDeDemonstracao;
    use DatabaseMigrations;

    public function test_migracoes_do_modelo_vendavel_descem_e_sobem_com_dados_no_banco(): void
    {
        $this->semearAcervo();
        $this->seed(\Database\Seeders\DocumentosSeeder::class);
        $documentosAntes = Documento::query()->count();

        // 16 passos: as 9 migrações do modelo vendável, a do site público (pedidos_proposta), a dos códigos de
        // recuperação do segundo fator, a do endereço de acesso único, a da fila de captura, a do volume sem
        // certificação e as duas da assinatura por toque. Migração nova soma 1.
        $this->assertSame(0, Artisan::call('migrate:rollback', ['--step' => 16, '--force' => true]));
        $this->assertFalse(Schema::hasTable('assinaturas_volume'));
        $this->assertFalse(Schema::hasColumn('users', 'codigos_recuperacao'));
        foreach (['volumes', 'paginas', 'dossies', 'classes', 'lotes', 'configuracoes_orgao', 'pedidos_lai', 'alertas', 'estacoes', 'pacotes_exportacao', 'pedidos_proposta', 'capturas'] as $tabela) {
            $this->assertFalse(Schema::hasTable($tabela), "A tabela {$tabela} deveria ter sido removida pelo down.");
        }
        $this->assertFalse(Schema::hasColumn('caixas', 'codigo_qr'));
        $this->assertTrue(Schema::hasTable('documentos'), 'Tabelas antigas não podem ser apagadas.');
        $this->assertSame($documentosAntes, Documento::query()->count(), 'O down não pode perder documentos.');

        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $this->assertTrue(Schema::hasTable('volumes'));
        $this->assertTrue(Schema::hasTable('capturas'));
        $this->assertTrue(Schema::hasColumn('volumes', 'motivo_sem_certificacao'));
        $this->assertTrue(Schema::hasColumn('caixas', 'codigo_qr'));
        $this->assertTrue(Schema::hasColumn('users', 'codigos_recuperacao'), 'A migração dos códigos de recuperação volta no migrate.');
    }
}
