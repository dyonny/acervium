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

- Site público (landing): `http://127.0.0.1:8000/` sem estar conectado. Conectado, o mesmo endereço abre o Acervo.
- Entrada: `http://127.0.0.1:8000/entrar`
- Protótipo de design: `http://127.0.0.1:8000/prototipo`
- Instalação que já tem dados: use `php artisan migrate` (só acrescenta tabelas), não `migrate:fresh`.
- As senhas de demonstração são geradas a cada `migrate:fresh --seed` e gravadas em
  `backend/storage/app/demonstracao-credenciais.txt` (ignorado pelo Git). Não há senha padrão.

Testes: `php artisan test` (dentro de `backend/`). O CI em `.github/workflows/testes.yml` roda os mesmos testes em cada push.

## Site público (landing)

A página de venda do Acervium (acervium.com.br) fica em `/` para quem não está conectado. Ela usa o mesmo
visual do sistema e não consulta o acervo: a busca da página é de demonstração, com 12 documentos fictícios
no próprio JavaScript.

| O quê | Onde |
|---|---|
| Tokens visuais compartilhados (cores, fonte, raios, foco) | `backend/public/css/tokens.css`, usado pelo sistema (`plataforma.css`) e pelo site |
| Página | `resources/views/layouts/site.blade.php`, `site/home.blade.php`, `site/partials/topo` e `rodape` |
| CSS e JS (arquivos estáticos, sem inline, compatíveis com a CSP) | `public/css/site.css`, `public/js/site.js` |
| Quem vê o site em `/` | `app/Http/Middleware/MostrarSiteAoVisitante.php` (antes de `auth`, ver `bootstrap/app.php`) |
| Imagem de compartilhamento (Open Graph, 1200×630) | `public/img/acervium-og.png` |
| Formulário "Pedir proposta" | `POST /proposta`, `app/Http/Controllers/PropostaController.php` |
| Pedidos gravados | tabela `pedidos_proposta` (model `PedidoProposta`) |
| E-mail de aviso à equipe | `app/Mail/NovoPedidoProposta.php`, enviado para `PROPOSTA_EMAIL` |
| Texto de privacidade do formulário (RASCUNHO) | `/privacidade#pedidos-de-proposta` |
| Comparação visual com o sistema | `docs/design/landing-x-sistema.png` |

**Formulário de proposta**
- Configure no `.env`: `PROPOSTA_EMAIL=` (quem recebe o aviso). Vazio: o pedido fica só no banco e o log avisa.
  O e-mail só sai de verdade com um `MAIL_MAILER` real (hoje `log`).
- Rode `php artisan migrate` para criar a tabela `pedidos_proposta`.
- Com JavaScript, envia sem recarregar e mostra "Pedido enviado. Respondemos em até 2 dias úteis." numa região
  `aria-live`. Sem JavaScript, o mesmo formulário funciona pelo envio normal.
- Proteções: CSRF, campo-armadilha para robôs (`pagina_web`), limite de 5 pedidos válidos por hora por IP.
- LGPD: consentimento obrigatório com link para a política. **O IP não é gravado**: só um HMAC dele, com a
  `APP_KEY`, como chave do limite no cache, por 1 hora.

**Testes do site**
- PHPUnit: `tests/Feature/SiteTest.php` e `tests/Feature/PropostaTest.php`.
- Navegador: `e2e/tests/site.spec.js` (larguras 1366, 768 e 390; busca, chips, âncoras, formulário, teclado e
  axe). O teste do formulário faz um envio real; `e2e/preparar-usuarios.sh` zera o limite de envios.
- Resultados da entrega (1º/12/2026):
  - axe (WCAG 2.2 AA): nenhuma violação; contraste mínimo medido em 5,41:1.
  - Lighthouse com `APP_ENV=production` no computador: 100 em desempenho, acessibilidade, boas práticas e SEO.
  - Lighthouse no celular (mediana de 3 medições): desempenho 96 (de 89 a 97 entre as medições), as outras três
    categorias 100.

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
- Segundo fator (aplicativo autenticador, TOTP): obrigatório para a equipe da plataforma e para admin e gestora das
  prefeituras (config `acervium.segundo_fator_obrigatorio`), opcional para os demais perfis em "Segurança da conta".
  Cadastro pelo QR na primeira entrada, 8 códigos de recuperação (só os hashes no banco, cada um vale uma vez) e
  redefinição pelo admin do órgão para quem perdeu o celular. Cada código do aplicativo vale uma vez.
- Auditoria append-only com hash encadeado (SHA-256). `Auditoria::verificarCadeia()` detecta alteração feita fora do modelo.
- Cabeçalhos: CSP estrita (`default-src 'self'`, sem inline), `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`, `Cache-Control: no-store` nas páginas da aplicação.
- Busca com `LIKE` escapado: curingas são tratados como texto.
- Exibição do explorador sempre por `textContent`, nunca `innerHTML`.
- Fontes servidas localmente. Única exceção a "nenhuma requisição de terceiros" (decisão de 1º/12/2026): as
  estatísticas de visitas do Cloudflare Web Analytics, sem cookies, só nas páginas públicas e só para visitantes
  (ver `CabecalhosSeguranca::ROTAS_COM_ESTATISTICAS`). Login e telas de quem está conectado mandam
  `Cache-Control: no-transform`, e a Cloudflare não injeta o script nelas.

## Pendências

**Bloqueadores para dados reais**
- **MariaDB do XAMPP com tabelas de permissão corrompidas** (`mysql.db`, `mysql.tables_priv`, `mysql.proxies_priv`). Por isso o teste roda em SQLite. O reparo exige parar o servidor e pode afetar permissões de outros bancos do mesmo XAMPP. Fazer backup completo de `C:\xampp\mysql\data` antes.
- Login pelo gov.br e chave física (WebAuthn), além do aplicativo autenticador que já existe.
- Armazenamento WORM (principal e réplica no Brasil), assinatura ICP-Brasil e carimbo do tempo.
- Retenção calculada por documento (não fixa em 10 anos).
- Graus de sigilo da LAI (TCI, autoridade, prazo) e parecer jurídico sobre LAI e LGPD.
- Pentest externo e auditoria de acessibilidade (WCAG 2.2 AA e eMAG).

**Engenharia**
- Migrar o explorador do protótipo para consumir a API (hoje o protótipo simula os dados no navegador).
- Exportação e portal só com documentos públicos aprovados (ainda não implementados).
- Gestão de usuários pela interface de administração.

**Site público (antes de publicar acervium.com.br)**
- Logo nova: quando a marca for revisada, trocar `public/img/acervium-simbolo.png`, os favicons e a imagem
  `public/img/acervium-og.png` (gerada com o símbolo atual).
- Texto da política de privacidade: a seção "Pedidos de proposta" está marcada RASCUNHO e tem o prazo de guarda
  como `[PRAZO A DEFINIR]`; o contato do encarregado (DPO) segue `[CONTATO A DEFINIR]`. Revisão jurídica.
- E-mail real de contato: confirmar `contato@acervium.com.br` (citado no formulário), definir `PROPOSTA_EMAIL`
  e configurar o envio de e-mail (`MAIL_MAILER`).
- Textos de venda: "Assinatura ICP-Brasil" e "réplica em data centers no país" saíram da landing (o sistema ainda
  não faz). Voltam quando houver assinador ICP-Brasil real e armazenamento no Brasil.
- **Pedidos de proposta fora do Brasil (decisão de 1º/12/2026, provisória):** o servidor atual (158.69.55.182) é da
  OVH, fora do Brasil, e grava nome, e-mail e WhatsApp de quem pede proposta. Aceito por ora; muda junto com a
  hospedagem no Brasil exigida pelo `CLAUDE.md`.
- Domínio: `acervium.com.br` (sem www) aponta direto para o servidor, sem a Cloudflare, e o HTTPS falha. Ligar o proxy
  da Cloudflare também nele (como no www) ou emitir o certificado no servidor; a canonical da landing usa esse endereço.
- Servidor de produção com compressão e cache longo dos arquivos estáticos (o Lighthouse aponta isso no `php -S`).

**Antes de qualquer exposição na internet**
- `APP_DEBUG=false`, `APP_URL` com HTTPS, `SESSION_SECURE_COOKIE=true`.
- Atrás de proxy reverso (nginx, balanceador, Cloudflare): `TRUSTED_PROXIES` com o IP ou a faixa do proxy.
  Sem isso os limites por IP valem para todos juntos e o HTTPS do proxy não é reconhecido (ver `config/trustedproxy.php`).
- Protótipo de design: com `APP_ENV=production` ele já fica desligado (`ACERVIUM_PROTOTIPO` força `true`/`false`).
- No servidor PHP: `expose_php = Off` (esconde a versão do PHP no cabeçalho `X-Powered-By`).
- Trocar as senhas de demonstração ou desativar os usuários de teste.
- Hospedagem com backup e monitoramento. Dados reais só no Brasil, conforme `CLAUDE.md`.

## Estrutura

```
backend/
  app/Support/Acesso.php        regra de acesso (escopo + checagem)
  app/Models/Auditoria.php      trilha encadeada, somente leitura
  app/Http/Controllers/         login, API de documentos, explorador, protótipo
  app/Http/Middleware/CabecalhosSeguranca.php
  app/Http/Middleware/MostrarSiteAoVisitante.php   site público em "/" para quem não está conectado
  app/Http/Controllers/PropostaController.php      formulário de proposta do site
  resources/views/site/         site público (landing)
  public/css/tokens.css         tokens visuais do sistema e do site
  public/css/site.css, public/js/site.js           estilo e script do site
  config/acervium.php           perfis e níveis
  database/migrations/          órgãos, fundos, tipos, séries, caixas, documentos, usuários, auditoria
  database/seeders/             dados fictícios (12.480 documentos, semente fixa)
  tests/Feature/                matriz de acesso, auditoria, login, cabeçalhos
prototipo/                      design estático (index.html + assets)
docs/revisao-ecc.md             revisão e plano de produção
```
