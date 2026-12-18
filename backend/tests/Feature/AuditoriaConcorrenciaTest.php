<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use PDOException;
use Tests\TestCase;

/**
 * Dois registros de auditoria no mesmo instante: o banco pode desfazer um deles (deadlock).
 * Sem a transação envolvente do RefreshDatabase, como numa requisição de verdade.
 */
class AuditoriaConcorrenciaTest extends TestCase
{
    use DatabaseMigrations;

    public function test_gravacao_desfeita_por_deadlock_e_refeita_e_a_cadeia_fica_integra(): void
    {
        Auditoria::registrar(null, 'login.ok', 'primeiro');

        $falhas = 1;
        Auditoria::creating(function () use (&$falhas) {
            if ($falhas-- > 0) {
                throw new PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction');
            }
        });

        $registro = Auditoria::registrar(null, 'medicao.boletim', 'competencia:2026-12');

        $this->assertSame(2, Auditoria::count(), 'O registro desfeito pelo banco é gravado na nova tentativa, uma vez só.');
        $this->assertSame(Auditoria::where('alvo', 'primeiro')->value('hash'), $registro->hash_anterior);
        $this->assertNull(Auditoria::verificarCadeia());
    }

    public function test_desiste_depois_das_tentativas_e_nao_grava_nada(): void
    {
        $chamadas = 0;
        Auditoria::creating(function () use (&$chamadas) {
            $chamadas++;
            throw new PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction');
        });

        try {
            Auditoria::registrar(null, 'login.ok');
            $this->fail('Deveria desistir depois de '.Auditoria::TENTATIVAS.' tentativas.');
        } catch (PDOException) {
            $this->assertSame(Auditoria::TENTATIVAS, $chamadas);
            $this->assertSame(0, Auditoria::count());
        }
    }
}
