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
|
| Perfis de operação: "operador" (digitalização, só público) e "auditor" (auditor
| externo, só público, lê a auditoria). Os perfis existem aqui, mas nenhum usuário
| é criado com eles automaticamente.
|
| "versao" é exibida no rodapé das páginas (layout da aplicação e páginas públicas).
*/

return [

    'demonstracao' => env('ACERVIUM_DEMONSTRACAO', true),

    'versao' => '4.0.0',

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
        'operador' => [
            'papel' => 'Operador de digitalização',
            'niveis' => ['publico'],
        ],
        'auditor' => [
            'papel' => 'Auditor externo',
            'niveis' => ['publico'],
        ],
        // Administrador: vê todos os níveis e todas as secretarias (sem restrição de fundo),
        // lê a auditoria e pode usar qualquer tela do sistema.
        'admin' => [
            'papel' => 'Administrador do sistema',
            'niveis' => ['publico', 'restrito', 'sigiloso'],
        ],
    ],

    /*
    | Menu lateral por perfil. "rota" é o nome de uma rota Laravel; "caminho" é um
    | caminho fixo. Só aparecem os itens cujo perfil do usuário está em "perfis".
    | Quem monta a lista é App\Support\Menu. Esconder o link não basta: cada tela
    | também confere o perfil no servidor.
    */
    'menu' => [
        [
            'chave' => 'acervo',
            'rotulo' => 'Acervo',
            'rota' => 'inicio',
            'perfis' => ['gestora', 'comissao', 'consulta', 'ouvidoria', 'operador', 'auditor', 'admin'],
        ],
        [
            'chave' => 'auditoria',
            'rotulo' => 'Auditoria',
            'rota' => 'auditoria',
            'perfis' => ['gestora', 'auditor', 'admin'],
        ],
        [
            'chave' => 'usuarios',
            'rotulo' => 'Usuários',
            'rota' => 'usuarios',
            'perfis' => ['admin'],
        ],
        [
            'chave' => 'prototipo',
            'rotulo' => 'Protótipo',
            'caminho' => '/prototipo',
            'perfis' => ['gestora', 'admin'],
        ],
    ],

];
