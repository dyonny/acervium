<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Ajustes de segurança para produção (análise de segurança de 1º/12/2026). Um teste por ajuste.
 */
class SegurancaProducaoTest extends TestCase
{
    use RefreshDatabase;

    public function test_nao_ha_rotas_publicas_de_storage(): void
    {
        $this->assertFalse(Route::has('storage.local'), 'GET storage/{path} não deve existir.');
        $this->assertFalse(Route::has('storage.local.upload'), 'PUT storage/{path} não deve existir.');
        $this->get('/storage/qualquer.pdf')->assertNotFound();
        $this->put('/storage/qualquer.pdf', ['x' => 1])->assertStatus(404);
    }
}
