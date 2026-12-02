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

### Proxy e HTTPS (Cloudflare na frente)
- **IP do visitante:** o WordOps já configura o Nginx com `real_ip_header CF-Connecting-IP` e as faixas da Cloudflare
  (`set_real_ip_from`). O PHP recebe o IP real, então `TRUSTED_PROXIES` fica vazio no `.env`. Para conferir:
  `grep -rh real_ip /etc/nginx`.
- **HTTPS até o servidor:** use na Cloudflare o modo SSL **Full (strict)**, com certificado válido no servidor
  (`wo site update acervium.com.br --letsencrypt`, ou um certificado de origem da Cloudflare). No modo *Flexible* a
  Cloudflare fala com o servidor por HTTP: senhas e sessões passam sem criptografia nesse trecho, e o Laravel
  gera links `http://`.
- **Domínio sem www:** o registro `acervium.com.br` precisa do proxy da Cloudflare ligado, como o `www`.
- Copie `deploy/nginx.conf.exemplo` para `/etc/nginx/sites-available/acervium`, ative e recarregue o Nginx.
- Emita o certificado: `sudo certbot --nginx -d acervium.com.br -d www.acervium.com.br`.

## 5. Depois do deploy
- Conferir: https://acervium.com.br/entrar, /apresentacao, /privacidade, /termos-lai.
- Entrar com um usuário e confirmar o menu do perfil.
- Apagar ou mover `backend/storage/app/demonstracao-credenciais.txt` depois de anotar as senhas, e trocar as senhas dos usuários de demonstração.

## 6. Atualizações
Roteiro usado no deploy de 1º/12/2026 (como root, no servidor). No zsh, cole como está e **não use `set -e`**
(ele fecha a sessão SSH no primeiro erro).

```bash
# Backup antes de tudo
DUMP=/var/backups/acervium/deploy-$(date +%F-%H%M).sql.gz
mysqldump --single-transaction --routines acervium_db | gzip > "$DUMP" && ls -lh "$DUMP"

cd /var/www/acervium.com.br/app
git fetch -q origin && git --no-pager log --oneline -1 origin/master   # confira o commit
php8.4 backend/artisan down
git pull --ff-only
cd backend
COMPOSER_ALLOW_SUPERUSER=1 php8.4 "$(command -v composer)" install --no-dev --optimize-autoloader --no-interaction -q
php8.4 artisan migrate --force
php8.4 artisan config:cache && php8.4 artisan route:cache && php8.4 artisan view:cache
chown -R www-data:www-data storage bootstrap/cache
chmod -R ug+rwX storage bootstrap/cache
systemctl reload php8.4-fpm
php8.4 artisan up
```

- **Dono das pastas: sempre `www-data`.** O Nginx do Acervium usa `fastcgi_pass php84`, que é o pool `www-php84`
  (`user = www-data`). O servidor tem vários sites, cada um com o seu usuário do PHP: **nunca** descubra o usuário
  com `ps ... | head`, que pega o pool de outro site (foi o que causou o erro 500 no deploy de 1º/12/2026).
- Migração nova que mexe em tabela existente: ensaiar antes numa cópia do banco (`acervium_ensaio`), como no deploy
  de 1º/12/2026.
- Conferir depois: `/` (landing), `/entrar`, `/privacidade` com 200; `/prototipo` com 404.

## Pendências antes de divulgar o link
- Preencher os "[CONTATO A DEFINIR]" das páginas públicas.
- Confirmar que o aviso "Demonstração – dados fictícios" aparece no sistema e no protótipo.
- O banco é SQLite nesta fase. Dados reais exigem MariaDB, backup testado e os itens de produção do README principal.

## Endurecimento do servidor

- **Sessões cifradas:** `SESSION_ENCRYPT=true` no `backend/.env`, depois `php8.4 artisan config:cache`. Quem estiver
  conectado precisa entrar de novo uma vez (as sessões antigas não são cifradas).
- **Versão do PHP escondida:** o cabeçalho `X-Powered-By` mostra a versão do PHP. No servidor (vale para todos os
  sites dele, sem efeito colateral):
  ```bash
  sed -i 's/^expose_php = On/expose_php = Off/' /etc/php/8.4/fpm/php.ini && systemctl reload php8.4-fpm
  ```
- **Senhas vazadas:** a troca de senha consulta `api.pwnedpasswords.com` (só os 5 primeiros caracteres do SHA-1 da
  senha). O servidor precisa conseguir sair para a internet nesse endereço; se não conseguir, a senha é aceita.

## 7. Monitoramento e backup (Etapa 4)

Scripts desta pasta:

| Script | O que faz | Quando roda |
|---|---|---|
| `verificar.sh` | Testa as páginas públicas, o espaço em disco, os erros do dia e a idade do último backup. Envia alerta se algo falhar. | A cada 10 minutos |
| `backup.sh` | Faz backup do banco MySQL, dos arquivos enviados e uma cópia do `.env`. Apaga o que tiver mais de 14 dias. | Uma vez por dia, de madrugada |
| `restaurar-teste.sh` | Restaura o backup mais recente num banco temporário e confere os dados. O banco de produção não muda. | Uma vez por mês |
| `alerta.sh` | Módulo usado pelos outros: grava o alerta em `/var/log/acervium-alertas.log` e, se configurado, envia para um webhook. | Usado pelos outros scripts |

**Configuração** (no cron, antes do comando):

- `ALERTA_WEBHOOK`: URL que recebe um POST com `{"text": "..."}`. Exemplo: Slack, Teams ou uma ponte para Telegram. Sem ela, o alerta fica só no arquivo de log.
- `BACKUP_DIR`: onde guardar os backups (padrão `/var/backups/acervium`).

**Instalação no servidor**

```bash
sudo mkdir -p /var/backups/acervium && sudo chmod 700 /var/backups/acervium
sudo chmod +x /var/www/acervium.com.br/app/deploy/*.sh
sudo crontab -e
```

Acrescente estas linhas (trocando o webhook pelo seu):

```
ALERTA_WEBHOOK=https://SEU-WEBHOOK-AQUI
*/10 * * * * /var/www/acervium.com.br/app/deploy/verificar.sh >> /var/log/acervium-verificacao.log 2>&1
30 2 * * * /var/www/acervium.com.br/app/deploy/backup.sh >> /var/log/acervium-backup.log 2>&1
0 4 1 * * /var/www/acervium.com.br/app/deploy/restaurar-teste.sh >> /var/log/acervium-restauracao.log 2>&1
```

**Tarefas agendadas do Laravel** (alertas de prazo, medição do armazenamento, integridade semanal, limpeza dos
pedidos de proposta com mais de 2 anos e, com a chave do OCR configurada, os resultados do OCR). Rodam com o
usuário do PHP do site (`www-data`), para os arquivos que elas criam continuarem graváveis pelo site:

```bash
sudo crontab -u www-data -e
```

```
* * * * * cd /var/www/acervium.com.br/app/backend && php8.4 artisan schedule:run >> /dev/null 2>&1
```

Para conferir: `sudo -u www-data php8.4 /var/www/acervium.com.br/app/backend/artisan schedule:list`.

**Cuidados**

- Os backups ficam no próprio servidor. Se o servidor falhar por completo, eles se perdem junto. Por isso é preciso copiar a pasta `/var/backups/acervium` para fora do servidor (outro servidor, armazenamento em nuvem no Brasil). Essa cópia ainda não está automatizada: depende da escolha do local.
- A cópia do `.env` contém a senha do banco e a chave da aplicação. Ela fica com permissão 600 e precisa seguir a mesma regra de guarda em qualquer lugar onde for copiada.
- O teste de restauração só roda no servidor, com `sudo mysql`. Ainda não foi executado contra o MySQL real.

## 8. E-mail (SMTP)

O aviso de cada pedido de proposta do site vai para `PROPOSTA_EMAIL`. Sem SMTP configurado (`MAIL_MAILER=log`), o
pedido fica só no banco e aparece no painel da plataforma (Pedidos de proposta).

1. No `backend/.env` do servidor, preencha (a senha fica só ali, nunca no repositório):
   ```
   MAIL_MAILER=smtp
   MAIL_HOST=<servidor SMTP>
   MAIL_PORT=587
   MAIL_USERNAME=<usuário>
   MAIL_PASSWORD=<senha>
   MAIL_SCHEME=null            # 587 com STARTTLS; use "smtps" na porta 465
   MAIL_FROM_ADDRESS="nao-responder@acervium.com.br"
   MAIL_FROM_NAME="Acervium"
   PROPOSTA_EMAIL=<quem recebe os pedidos>
   ```
2. Recarregue a configuração: `php8.4 artisan config:cache && systemctl reload php8.4-fpm`.
3. Teste o envio: `php8.4 artisan acervium:testar-email` (vai para o `PROPOSTA_EMAIL`) ou
   `php8.4 artisan acervium:testar-email outro@endereco.com.br`. O comando mostra o servidor usado, nunca a senha.
4. Para o e-mail não cair no spam, o domínio do remetente precisa de SPF e DKIM (e DMARC) apontando para o serviço de
   SMTP escolhido, no DNS da Cloudflare.
