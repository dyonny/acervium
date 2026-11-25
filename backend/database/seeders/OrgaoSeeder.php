<?php

namespace Database\Seeders;

use App\Models\Orgao;
use Illuminate\Database\Seeder;

class OrgaoSeeder extends Seeder
{
    public function run(): void
    {
        Orgao::query()->updateOrCreate(
            ['sigla' => 'ROS'],
            ['nome' => 'Prefeitura Municipal de Rosário – MA', 'uf' => 'MA', 'demonstracao' => true]
        );
    }
}
