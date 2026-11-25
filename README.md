# Acervium

Sistema de digitalização e arquivo público municipal (WeZ Agência Digital, Maranhão).

**Estado: protótipo de teste com dados fictícios.** Não está pronto para dados reais. Veja [Pendências](#pendências).

- `backend/`: aplicação Laravel 12 (PHP 8.2). Autenticação, matriz de acesso no servidor, API de documentos, auditoria encadeada.
- `prototipo/`: página única de design (`index.html`). A lista de dados ainda é simulada no navegador. Migrar isso para a API é a próxima etapa.
- `docs/revisao-ecc.md`: revisão de arquitetura e o plano de produção (F0 a F8).

Todos os nomes, CPFs, números e documentos são **fictícios**.

## Como rodar localmente (Windows + XAMPP)

Pré-requisitos: PHP 8.2 (o do XAMPP serve) e o Composer em `C:\xampp\composer\composer.phar`.

```bash
cd backend
php -d memory_limit=-1 C:/xampp/composer/composer.phar install
cp .env.example .env            # só na primeira vez; depois ajuste se necessário
php artisan key:generate        # só na primeira vez
php artisan migrate:fresh --seed
php artisan serve               # http://127.0.0.1:8000
```

- Entrada: `http://127.0.0.1:8000/entrar`
- Protótipo de design: `http://127.0.0.1:8000/prototipo`
- As senhas de demonstração são geradas a cada `migrate:fresh --seed` e gravadas em
  `backend/storage/app/demonstracao-credenciais.txt` (ignorado pelo Git). Não há senha padrão.

Testes: `php artisan test` (dentro de `backend/`). O CI em `.github/workflows/testes.yml` roda os mesmos testes em cada push.

## Níveis de acesso

A regra fica em `backend/config/acervium.php` e em `App\Support\Acesso`. A mesma regra aparece como filtro de consulta (listas) e como checagem por documento. Um teste garante que as duas dão o mesmo resultado.

| Perfil | Público | Restrito | Sigiloso | Secretaria |
|---|:-:|:-:|:-:|---|
| Gestora de arquivo | sim | sim | sim | todas |
| Comissão de avaliação | sim | sim | não | todas |
| Consulta (Finanças) | sim | sim | não | só Finanças, mais os públicos |
| Ouvidoria (LAI) | sim | não | não | — |
| Operador de digitalização (`operador`) | sim | não | não | — |
| Auditor externo (`auditor`) | sim | não | não | — |

Os perfis `operador` e `auditor` existem na configuração, mas nenhum usuário é criado com eles nesta etapa. O auditor lê a auditoria (`/api/auditoria`, somente gestora e auditor).

Documento sem permissão responde **404 com o mesmo corpo** de um código inexistente. A tentativa fica registrada na auditoria como `documento.negado`.

## Segurança já implementada

- Autorização **no servidor**, dentro da consulta SQL, antes da paginação. Nada é filtrado depois.
- Identificador público é o código do documento, nunca o id sequencial.
- Login com limite de 5 tentativas por minuto, por par (e-mail, IP). Mensagem genérica de erro.
- Auditoria append-only com hash encadeado (SHA-256). `Auditoria::verificarCadeia()` detecta alteração feita fora do modelo.
- Cabeçalhos: CSP estrita (`default-src 'self'`, sem inline), `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`, `Cache-Control: no-store` nas páginas da aplicação.
- Busca com `LIKE` escapado: curingas são tratados como texto.
- Exibição do explorador sempre por `textContent`, nunca `innerHTML`.
- Fontes servidas localmente; nenhuma requisição de terceiros.

## Pendências

**Bloqueadores para dados reais**
- **MariaDB do XAMPP com tabelas de permissão corrompidas** (`mysql.db`, `mysql.tables_priv`, `mysql.proxies_priv`). Por isso o teste roda em SQLite. O reparo exige parar o servidor e pode afetar permissões de outros bancos do mesmo XAMPP. Fazer backup completo de `C:\xampp\mysql\data` antes.
- Autenticação de dois fatores (TOTP, WebAuthn ou gov.br) e confirmação em duas etapas no servidor. Hoje existe só senha.
- Armazenamento WORM (principal e réplica no Brasil), assinatura ICP-Brasil e carimbo do tempo.
- Retenção calculada por documento (não fixa em 10 anos).
- Graus de sigilo da LAI (TCI, autoridade, prazo) e parecer jurídico sobre LAI e LGPD.
- Pentest externo e auditoria de acessibilidade (WCAG 2.2 AA e eMAG).

**Engenharia**
- Migrar o explorador do protótipo para consumir a API (hoje o protótipo simula os dados no navegador).
- Exportação e portal só com documentos públicos aprovados (ainda não implementados).
- Gestão de usuários pela interface de administração.

**Antes de qualquer exposição na internet**
- `APP_DEBUG=false`, `APP_URL` com HTTPS, `SESSION_SECURE_COOKIE=true`.
- Trocar as senhas de demonstração ou desativar os usuários de teste.
- Hospedagem com backup e monitoramento. Dados reais só no Brasil, conforme `CLAUDE.md`.

## Estrutura

```
backend/
  app/Support/Acesso.php        regra de acesso (escopo + checagem)
  app/Models/Auditoria.php      trilha encadeada, somente leitura
  app/Http/Controllers/         login, API de documentos, explorador, protótipo
  app/Http/Middleware/CabecalhosSeguranca.php
  config/acervium.php           perfis e níveis
  database/migrations/          órgãos, fundos, tipos, séries, caixas, documentos, usuários, auditoria
  database/seeders/             dados fictícios (12.480 documentos, semente fixa)
  tests/Feature/                matriz de acesso, auditoria, login, cabeçalhos
prototipo/                      design estático (index.html + assets)
docs/revisao-ecc.md             revisão e plano de produção
```
