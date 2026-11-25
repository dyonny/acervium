#!/usr/bin/env bash
# Instalação da demonstração do Acervium no servidor criado pelo WordOps.
# Rodar como root, no servidor, depois de:  sudo wo site create acervium.com.br --mysql --php84
#
# Uso:
#   sudo bash instalar.sh                 (pede a senha do banco sem mostrar na tela)
#   REPO_URL=https://... sudo -E bash instalar.sh   (se o repositório for acessado por HTTPS)
#
# O script NÃO grava senhas em arquivos do repositório. A senha do banco fica só no backend/.env
# do servidor, com permissão restrita.

set -euo pipefail

SITE="acervium.com.br"
APP_DIR="/var/www/${SITE}/app"
REPO_URL="${REPO_URL:-git@github.com:dyonny/acervium.git}"
PHP_BIN="${PHP_BIN:-php8.4}"
DB_NAME="${DB_NAME:-acervium_db}"
DB_USER="${DB_USER:-acervium}"

if [[ $EUID -ne 0 ]]; then
    echo "Rode como root (sudo)." >&2
    exit 1
fi

echo "==> Código"
if [[ -d "${APP_DIR}/.git" ]]; then
    git -C "${APP_DIR}" pull --ff-only
else
    mkdir -p "$(dirname "${APP_DIR}")"
    git clone "${REPO_URL}" "${APP_DIR}"
fi

echo "==> Composer"
if ! command -v composer >/dev/null 2>&1; then
    curl -sS https://getcomposer.org/installer | "${PHP_BIN}" -- --install-dir=/usr/local/bin --filename=composer
fi
cd "${APP_DIR}/backend"
COMPOSER_ALLOW_SUPERUSER=1 "${PHP_BIN}" "$(command -v composer)" install --no-dev --optimize-autoloader --no-interaction

echo "==> Configuração (.env)"
if [[ ! -f .env ]]; then
    cp ../deploy/env.producao.example .env
    read -r -s -p "Senha do usuário '${DB_USER}' no MySQL: " DB_PASS; echo
    if [[ -z "${DB_PASS}" ]]; then
        echo "Senha vazia. Abortando." >&2
        exit 1
    fi
    # Escreve a senha no .env sem passá-la em linha de comando visível
    DB_PASS="${DB_PASS}" "${PHP_BIN}" -r '
        $f = ".env"; $s = file_get_contents($f);
        $s = preg_replace("/^DB_PASSWORD=.*$/m", "DB_PASSWORD=".getenv("DB_PASS"), $s);
        $s = preg_replace("/^DB_DATABASE=.*$/m", "DB_DATABASE='"${DB_NAME}"'", $s);
        $s = preg_replace("/^DB_USERNAME=.*$/m", "DB_USERNAME='"${DB_USER}"'", $s);
        file_put_contents($f, $s);
    '
    unset DB_PASS
    "${PHP_BIN}" artisan key:generate --force
fi
chmod 600 .env

echo "==> Permissões"
mkdir -p storage bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache
chmod -R ug+rwX storage bootstrap/cache

echo "==> Banco: migrations"
"${PHP_BIN}" artisan migrate --force

echo "==> Banco: dados de demonstração (só na primeira vez)"
USUARIOS=$("${PHP_BIN}" artisan tinker --execute='echo App\Models\User::count();' 2>/dev/null | tail -1 | tr -dc '0-9')
if [[ "${USUARIOS:-0}" == "0" ]]; then
    "${PHP_BIN}" artisan db:seed --force
    echo "    Senhas de demonstração em: ${APP_DIR}/backend/storage/app/demonstracao-credenciais.txt"
    echo "    Leia e apague o arquivo depois (rm) para não ficar exposto."
else
    echo "    Já existem ${USUARIOS} usuários. Não reexecutei o seed (ele trocaria as senhas)."
fi

echo "==> Cache de produção"
"${PHP_BIN}" artisan config:cache
"${PHP_BIN}" artisan route:cache
"${PHP_BIN}" artisan view:cache

echo "==> Nginx: webroot apontando para backend/public"
NGINX_CONF="/etc/nginx/sites-available/${SITE}"
if grep -q "root /var/www/${SITE}/htdocs;" "${NGINX_CONF}"; then
    sed -i "s|root /var/www/${SITE}/htdocs;|root ${APP_DIR}/backend/public;|" "${NGINX_CONF}"
fi
nginx -t
systemctl reload nginx

echo "==> Teste local (sem depender do DNS)"
for rota in / /entrar /apresentacao /privacidade /termos-lai; do
    codigo=$(curl -s -o /dev/null -w "%{http_code}" -H "Host: ${SITE}" "http://127.0.0.1${rota}")
    echo "    ${codigo}  ${rota}"
done
echo "Pronto. Quando o DNS apontar para este servidor, rode:  wo site update ${SITE} -le"
