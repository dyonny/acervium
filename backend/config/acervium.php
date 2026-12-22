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

    // Faixa "Demonstração – dados fictícios" no topo das telas (layouts e telas de login).
    // Ligada por padrão (protótipo e testes). Em produção com cliente real: ACERVIUM_DEMONSTRACAO=false.
    'demonstracao' => env('ACERVIUM_DEMONSTRACAO', true),

    // Endereço principal do Acervium (sem "www."). Os clientes com endereço próprio (orgaos.endereco_acesso)
    // usam subdomínios dele; subdomínio que não é de nenhum cliente responde 404. Padrão: o host do APP_URL.
    'dominio' => env('ACERVIUM_DOMINIO', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST) ?: 'localhost'),

    'versao' => '4.0.0',

    // Protótipo de design (/prototipo): página com dados simulados e CSP mais frouxa (script e estilo inline).
    // Ligado em desenvolvimento e teste; desligado em produção, a não ser que ACERVIUM_PROTOTIPO=true.
    // Vazio = padrão pelo ambiente; "true"/"false" forçam.
    'prototipo' => (function (): bool {
        $valor = env('ACERVIUM_PROTOTIPO');

        return $valor === null || $valor === ''
            ? env('APP_ENV', 'production') !== 'production'
            : filter_var($valor, FILTER_VALIDATE_BOOLEAN);
    })(),

    // Para onde vai o aviso de cada pedido de proposta do site público (POST /proposta). Vazio: fica só no banco.
    'proposta_email' => env('PROPOSTA_EMAIL'),

    // Perfis de prefeitura que precisam do segundo fator (aplicativo autenticador). Os demais podem ligar se quiserem.
    'segundo_fator_obrigatorio' => ['admin', 'gestora'],
    // Limite geral de pedidos de proposta por dia (todos os IPs juntos), contra robô que troca de IP.
    'proposta_limite_diario' => (int) env('PROPOSTA_LIMITE_DIARIO', 100),
    // LGPD: pedidos de proposta são apagados depois deste prazo (acervium:limpar-propostas, todo dia). Padrão: 2 anos.
    'proposta_retencao_dias' => (int) env('PROPOSTA_RETENCAO_DIAS', 730),

    // Rótulo do perfil da equipe da plataforma (fora de "perfis": o admin de cliente não pode atribuí-lo).
    'papel_plataforma' => 'Equipe da plataforma',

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
            'chave' => 'painel',
            'rotulo' => 'Painel',
            'rota' => 'painel',
            'perfis' => ['gestora', 'comissao', 'consulta', 'ouvidoria', 'operador', 'auditor', 'admin'],
        ],
        [
            'chave' => 'acervo',
            'rotulo' => 'Acervo',
            'rota' => 'inicio',
            'perfis' => ['gestora', 'comissao', 'consulta', 'ouvidoria', 'operador', 'auditor', 'admin'],
        ],
        [
            'chave' => 'captura',
            'rotulo' => 'Digitalização',
            'rota' => 'digitalizacao',
            'perfis' => ['gestora', 'operador', 'admin'],
        ],
        [
            'chave' => 'conferencia',
            'rotulo' => 'Conferência',
            'rota' => 'digitalizacao.conferencia',
            'perfis' => ['gestora', 'operador', 'admin'],
        ],
        [
            'chave' => 'estrutura',
            'rotulo' => 'Estrutura do acervo',
            'rota' => 'estrutura',
            'perfis' => ['gestora', 'admin'],
            'orgao_inteiro' => true,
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
            'chave' => 'meu_contrato',
            'rotulo' => 'Meu contrato',
            'rota' => 'meu-contrato',
            'perfis' => ['admin'],
        ],
        [
            // Equipe que opera o Acervium (sem órgão; só este item).
            'chave' => 'plataforma',
            'rotulo' => 'Painel da plataforma',
            'rota' => 'plataforma',
            'perfis' => ['plataforma'],
        ],
        [
            // Gestão do contrato (seções 12 e 13): só para quem responde pelo órgão inteiro (sem secretaria).
            'chave' => 'gestao',
            'rotulo' => 'Gestão',
            'rota' => 'gestao',
            'perfis' => ['gestora', 'admin'],
            'orgao_inteiro' => true,
        ],
        [
            'chave' => 'lai',
            'rotulo' => 'Pedidos LAI',
            'rota' => 'lai',
            'perfis' => ['ouvidoria', 'gestora', 'admin'],
            'modulo' => 'portal_lai',
        ],
        [
            'chave' => 'campo',
            'rotulo' => 'Leitura de caixa',
            'rota' => 'campo',
            'perfis' => ['gestora', 'operador', 'admin'],
            'modulo' => 'campo',
        ],
        [
            'chave' => 'prototipo',
            'rotulo' => 'Protótipo',
            'caminho' => '/prototipo',
            'config' => 'acervium.prototipo', // some do menu quando o protótipo está desligado
            'perfis' => ['gestora', 'admin'],
        ],
    ],

    /*
    | OCR (decisão D2; especificação, seção 8): o Laravel publica um pedido por volume numa lista do
    | Redis e o worker Python (worker/ocr) devolve o texto por página em outra lista. Em teste, a fila
    | fica em memória. O comando acervium:ocr-resultados registra os resultados nas páginas.
    */
    'ocr' => [
        'driver' => env('ACERVIUM_OCR_DRIVER', 'redis'), // redis | memoria
        'fila_pedidos' => env('ACERVIUM_OCR_FILA_PEDIDOS', 'acervium:ocr:pedidos'),
        'fila_resultados' => env('ACERVIUM_OCR_FILA_RESULTADOS', 'acervium:ocr:resultados'),
        'idioma' => 'por',
        // HMAC de pedido e resultado (mesma chave no worker). Obrigatória para pedir OCR.
        'chave' => env('ACERVIUM_OCR_CHAVE'),
        'pasta_saida' => env('ACERVIUM_OCR_PASTA_SAIDA', storage_path('app/pdfa')),
    ],

    /*
    | QR das capas e separadores (seção 6): JSON curto assinado com HMAC-SHA256. A chave fica só no
    | .env do servidor (ACERVIUM_QR_CHAVE) e é a mesma configurada no worker. Sem chave, nada é assinado.
    */
    'qr' => [
        'chave' => env('ACERVIUM_QR_CHAVE'),
    ],

    /*
    | Certificação (seção 7, passo 10): hash SHA-256, assinatura e carimbo do tempo por volume.
    | Nesta rodada só existe o assinador de TESTE (certificado gerado na hora ou apontado no .env);
    | certificado ICP-Brasil real e carimbo real ficam fora do escopo (especificação, seção 15).
    | Nunca commitar certificado nem senha: caminhos e senha vêm do .env.
    */
    // Assinatura por toque: o Python que monta a versão assinada (pikepdf, reportlab e Pillow).
    'assinatura' => [
        'python' => env('ACERVIUM_ASSINATURA_PYTHON', '/usr/bin/python3'),
        // Empresa que opera a plataforma: aparece na folha de assinaturas e na conferência pública.
        // Acervium é a marca do produto; quem responde pela plataforma é a operadora. CNPJ de teste até o real ir para o .env.
        'operadora_nome' => env('ACERVIUM_OPERADORA_NOME', 'EVORIUN CAPACITAÇÃO E SOLUÇÕES DIGITAIS LTDA.'),
        'operadora_cnpj' => env('ACERVIUM_OPERADORA_CNPJ', 'XX.XXX.XXX/XXXX-XX'),
    ],

    'certificacao' => [
        'assinador' => env('ACERVIUM_ASSINADOR', 'teste'),
        'certificado' => env('ACERVIUM_CERT_ARQUIVO'),
        'chave_privada' => env('ACERVIUM_CERT_CHAVE'),
        'senha' => env('ACERVIUM_CERT_SENHA'),
        'disco' => env('ACERVIUM_DISCO_ACERVO', 'local'),
    ],

    /*
    | Exportação BagIt e devolução do acervo (seção 12). O pacote fica no próprio servidor.
    */
    'exportacao' => [
        'disco' => env('ACERVIUM_DISCO_EXPORTACAO', 'local'),
    ],

    /*
    | Estações de escaneamento sem internet (seção 13, item 12; worker/estacao). Cada estação tem o próprio
    | segredo HMAC (comando acervium:estacao-criar). Tamanho máximo de um arquivo enviado, em KB.
    */
    'estacao' => [
        'max_kb' => (int) env('ACERVIUM_ESTACAO_MAX_KB', 512000),
    ],

    /*
    | Assistente de IA (seção 13, item 14): desligado por padrão (seção 15). Mesmo ligado, só propõe; um
    | servidor aprova cada ação, e sigilosos e saúde nunca são enviados (App\Support\Soberania).
    */
    'assistente' => [
        'provedor' => env('ACERVIUM_ASSISTENTE', 'desligado'),
    ],

];
