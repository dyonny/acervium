# Acervium

**Acervium** é um sistema de digitalização e arquivo público municipal. Ele transforma caixas de papel de prefeituras em um acervo digital com valor legal, e fica fácil de consultar.

Um operador escaneia os documentos em lote. Capas e separadores com QR organizam processos, volumes e peças sem digitação. O OCR em português roda no próprio servidor, sem custo por página. Cada volume é certificado conforme o Decreto 10.278/2020: PDF/A, hash SHA-256, assinatura ICP-Brasil e carimbo do tempo. Depois ele é guardado em armazenamento imutável no Brasil.

A busca leva direto à folha certa ("Processo 0123/2014, vol. 1, fl. 37") e respeita o sigilo e as permissões antes de mostrar qualquer resultado. Toda ação fica registrada em auditoria encadeada. A tabela de temporalidade segue o CONARQ, e o descarte sempre passa pela comissão (CPAD).

O acervo é sempre da prefeitura: pode ser exportado completo, em formato aberto, a qualquer momento.

> Os documentos, nomes, CPFs e números do repositório são **fictícios**. A demonstração usa a "Prefeitura Municipal de Rosário – MA" como modelo.

## Status do projeto

**Em produção** ([acervium.com.br](https://acervium.com.br)), sem dados reais de prefeituras:

- site público e formulário "Pedir proposta", com os pedidos no painel da equipe;
- login com segundo fator por aplicativo autenticador (TOTP), obrigatório para admin e gestora;
- proteções de login: limite por e-mail e IP, anti-robô sem serviço de terceiros e checagem de senhas vazadas;
- matriz de acesso por sigilo e secretaria, aplicada no servidor (quem não pode ver recebe o mesmo 404 de um documento inexistente);
- auditoria só de acréscimo, com hash encadeado (SHA-256);
- API de documentos.

**Em construção (Fase 3 da [especificação](docs/ESPECIFICACAO.md)).** O código e os testes já existem no backend, mas ainda não estão prontos para dados reais:

- modelo do acervo: dossiê, volume, peça e página, com os 13 metadados do Decreto no volume;
- OCR: o Laravel publica pedidos no Redis, e o worker Python roda o OCRmyPDF;
- certificação: bloqueio por contagem de folhas, hash, volume imutável e juntada. A assinatura e o carimbo do tempo usam só um **assinador de teste**.

**Falta para receber dados reais** (detalhes em [`docs/arquitetura-backend.md`](docs/arquitetura-backend.md)):

- assinatura ICP-Brasil (PAdES) e carimbo do tempo reais;
- armazenamento S3 no Brasil com object lock (WORM), principal e réplica;
- busca no OpenSearch, tolerante a acento e a erro de OCR (hoje a busca é por `LIKE` no banco);
- Laravel Horizon e uma primeira execução das migrações em MariaDB (os testes rodam em SQLite);
- ligar o protótipo de telas (`prototipo/`) à API: hoje ele simula os dados no navegador.

## Arquitetura

| Parte | Tecnologia | Onde |
|---|---|---|
| Aplicação e API | PHP 8.2+, Laravel 12 | `backend/` |
| Banco de dados | MariaDB em produção; SQLite no desenvolvimento e nos testes | `backend/database/` |
| Fila | Redis, com Laravel Horizon em produção | `backend/app/Servicos/Ocr` |
| Busca | Interface `BuscaFolhas`; hoje no banco, com OpenSearch (Laravel Scout) previsto | `backend/app/Busca` |
| OCR | Worker Python 3.11+ com OCRmyPDF + Tesseract em português, em CPU | `worker/ocr` |
| Estação de escaneamento | Python 3.11+, só biblioteca padrão; funciona sem internet e envia quando a rede volta | `worker/estacao` |
| Armazenamento do acervo | S3 compatível no Brasil, com object lock pelo prazo da tabela de temporalidade (planejado) | `ACERVIUM_DISCO_ACERVO` |
| Protótipo de telas | Um arquivo HTML, com dados simulados | `prototipo/index.html` |

Decisões e regras: [`docs/ESPECIFICACAO.md`](docs/ESPECIFICACAO.md) e [`CLAUDE.md`](CLAUDE.md).

## Como rodar localmente

Requisitos: PHP 8.2 ou mais novo, com as extensões `mbstring`, `intl`, `pdo_sqlite`, `sqlite3`, `zip`, `fileinfo`, `curl`, `openssl` e `bcmath`, e o [Composer](https://getcomposer.org/). No Windows, o PHP do XAMPP serve.

```sh
cd backend
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite      # no Windows (PowerShell): New-Item database/database.sqlite
php artisan migrate:fresh --seed    # apaga o banco local e cria o acervo fictício
php artisan serve                   # http://127.0.0.1:8000
```

- `/` mostra o site público para quem não está conectado; conectado, abre o acervo.
- `/entrar` é a tela de login. As senhas de demonstração são geradas a cada `migrate:fresh --seed` e gravadas em `backend/storage/app/demonstracao-credenciais.txt`, que não vai para o Git. Não existe senha padrão.
- Em uma instalação que já tem dados, use `php artisan migrate`, que só acrescenta tabelas.
- O OCR de verdade precisa do OCRmyPDF, do Tesseract e do Redis. A instalação está em [`worker/ocr/README.md`](worker/ocr/README.md).

## Como rodar os testes

```sh
cd backend && php artisan test                                  # PHP (PHPUnit)
cd worker/ocr && python -m unittest discover -s tests -t .      # worker de OCR (o teste com OCRmyPDF real é pulado sem ele)
cd worker/estacao && python -m unittest discover -s tests -t .  # estação de escaneamento
```

Os testes de ponta a ponta (Playwright, em `e2e/`) precisam do servidor rodando, do acervo fictício e dos usuários criados por `e2e/preparar-usuarios.sh`. O passo a passo completo está no workflow [`.github/workflows/testes.yml`](.github/workflows/testes.yml), que roda todos os testes a cada push e a cada pull request.

## Segurança

Achou uma vulnerabilidade? **Não abra issue pública.** Veja [`SECURITY.md`](SECURITY.md).

Segredos (chaves HMAC do QR e do OCR, certificados, senhas) ficam só no `.env` e nunca entram no repositório. O `.env.example` traz as variáveis vazias.

## Como contribuir

Veja [`CONTRIBUTING.md`](CONTRIBUTING.md).

## Licença

[GNU AGPL-3.0](LICENSE) ou posterior. Quem oferecer o Acervium como serviço pela rede, com ou sem modificações, precisa disponibilizar o código-fonte dessa versão aos usuários do serviço.

## Autor

[WeZ Agência Digital](https://acervium.com.br), Maranhão. Site: [acervium.com.br](https://acervium.com.br).
