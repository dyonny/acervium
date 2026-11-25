# Implantação de demonstração em acervium.com.br

Objetivo: colocar o sistema no ar para teste, com dados fictícios. Não é ambiente para dados reais.

## 1. O que o servidor precisa
- Linux com acesso SSH.
- PHP 8.2 com as extensões: mbstring, intl, pdo_sqlite, sqlite3, zip, fileinfo, curl, openssl, tokenizer, xml, ctype, json, bcmath.
- Nginx (ou Apache) e PHP-FPM 8.2.
- Composer 2.
- Git, para baixar o código do GitHub (repositório privado `dyonny/acervium`), com chave de deploy somente leitura.
- Certbot para o certificado HTTPS.

## 2. Código e permissões
```bash
sudo mkdir -p /var/www/acervium && cd /var/www/acervium
git clone git@github.com:dyonny/acervium.git .
cd backend
composer install --no-dev --optimize-autoloader --no-interaction
cp ../deploy/env.producao.example .env   # depois preencher APP_KEY
php artisan key:generate
touch database/database.sqlite
php artisan migrate --force
php artisan db:seed --force              # gera as senhas de demonstração
chmod -R ug+rw storage bootstrap/cache database
```

## 3. Cache e otimização
```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

## 4. Web server e HTTPS
- Copie `deploy/nginx.conf.exemplo` para `/etc/nginx/sites-available/acervium`, ative e recarregue o Nginx.
- Emita o certificado: `sudo certbot --nginx -d acervium.com.br -d www.acervium.com.br`.

## 5. Depois do deploy
- Conferir: https://acervium.com.br/entrar, /apresentacao, /privacidade, /termos-lai.
- Entrar com um usuário e confirmar o menu do perfil.
- Apagar ou mover `backend/storage/app/demonstracao-credenciais.txt` depois de anotar as senhas, e trocar as senhas dos usuários de demonstração.

## 6. Atualizações
```bash
cd /var/www/acervium && git pull
cd backend && composer install --no-dev --optimize-autoloader && php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

## Pendências antes de divulgar o link
- Preencher os "[CONTATO A DEFINIR]" das páginas públicas.
- Confirmar que o aviso "Demonstração – dados fictícios" aparece no sistema e no protótipo.
- O banco é SQLite nesta fase. Dados reais exigem MariaDB, backup testado e os itens de produção do README principal.
