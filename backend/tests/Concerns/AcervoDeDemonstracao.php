<?php

namespace Tests\Concerns;

use App\Models\Dossie;
use App\Models\Fundo;
use App\Models\User;
use Database\Seeders\ClassesSeeder;
use Database\Seeders\DossiesSeeder;
use Database\Seeders\EstruturaSeeder;
use Database\Seeders\OrgaoSeeder;
use Database\Seeders\TiposDocumentaisSeeder;

/**
 * Sobe o acervo fictício de Rosário (estrutura, plano de classificação e processos) sem o
 * UsuariosSeeder, que grava senhas em storage/app e não deve rodar em teste.
 */
trait AcervoDeDemonstracao
{
    protected function semearAcervo(): void
    {
        $this->seed([OrgaoSeeder::class, TiposDocumentaisSeeder::class, EstruturaSeeder::class, ClassesSeeder::class, DossiesSeeder::class, \Database\Seeders\GestaoSeeder::class, \Database\Seeders\PlataformaSeeder::class]);
    }

    protected function dossie(string $codigo): Dossie
    {
        return Dossie::query()->where('codigo', $codigo)->firstOrFail();
    }

    protected function usuario(string $perfil, ?string $siglaFundo = null): User
    {
        $fundoId = $siglaFundo ? Fundo::query()->where('sigla', $siglaFundo)->value('id') : null;

        $orgaoId = \App\Models\Orgao::query()->where('sigla', 'ROS')->value('id');

        return User::factory()->create(['perfil' => $perfil, 'fundo_id' => $fundoId, 'orgao_id' => $orgaoId, 'ativo' => true]);
    }
}
