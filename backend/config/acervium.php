<?php

/*
|--------------------------------------------------------------------------
| Acervium: perfis de acesso
|--------------------------------------------------------------------------
| Espelha a matriz de permissões do protótipo (prototipo/index.html, PERFIS).
| "niveis" lista os níveis de sigilo que o perfil pode ver. Público é sempre
| visível a qualquer usuário ativo. A restrição por secretaria vem do campo
| users.fundo_id: quando preenchido, restrito e sigiloso só aparecem se forem
| da mesma secretaria. Este arquivo é a fonte única da regra; a consulta SQL
| e a checagem de um documento são geradas a partir dele (App\Support\Acesso).
*/

return [

    'demonstracao' => env('ACERVIUM_DEMONSTRACAO', true),

    'perfis' => [
        'gestora' => [
            'papel' => 'Gestora de arquivo',
            'niveis' => ['publico', 'restrito', 'sigiloso'],
        ],
        'comissao' => [
            'papel' => 'Comissão de avaliação',
            'niveis' => ['publico', 'restrito'],
        ],
        'consulta' => [
            'papel' => 'Consulta',
            'niveis' => ['publico', 'restrito'],
        ],
        'ouvidoria' => [
            'papel' => 'Ouvidoria (LAI)',
            'niveis' => ['publico'],
        ],
    ],

];
