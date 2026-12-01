<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Acervo de demonstração completo: órgão, tipos, estrutura, usuários por perfil e documentos.
 * Todos os dados são fictícios.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            OrgaoSeeder::class,
            TiposDocumentaisSeeder::class,
            EstruturaSeeder::class,
            ClassesSeeder::class,
            UsuariosSeeder::class,
            DocumentosSeeder::class,
            DossiesSeeder::class,
            GestaoSeeder::class,
            PlataformaSeeder::class,
        ]);
    }
}
