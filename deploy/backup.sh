#!/usr/bin/env bash
# Backup do Acervium: banco MySQL, arquivos enviados (storage/app) e cópia do .env.
# Rodar pelo cron, uma vez por dia (ver deploy/README.md). Mantém os últimos 14 dias.
#
# Os backups ficam em BACKUP_DIR (padrão /var/backups/acervium), com permissão 700.
# Para proteger de falha do servidor, copie a pasta também para fora dele (ver README).

set -uo pipefail

DIR="$(cd "$(dirname "$0")" && pwd)"
# shellcheck source=alerta.sh
source "$DIR/alerta.sh"

APP_DIR="${APP_DIR:-/var/www/acervium.com.br/app}"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/acervium}"
DIAS_RETENCAO="${DIAS_RETENCAO:-14}"
ENV_FILE="${APP_DIR}/backend/.env"
DATA="$(date '+%Y%m%d-%H%M')"
falhas=0

if [[ ! -f "${ENV_FILE}" ]]; then
    alertar "Backup não rodou" "arquivo ${ENV_FILE} não encontrado"
    exit 1
fi

umask 077
mkdir -p "${BACKUP_DIR}"
chmod 700 "${BACKUP_DIR}"

# Lê uma variável do .env sem executar o arquivo.
lerenv() {
    grep -E "^$1=" "${ENV_FILE}" | head -1 | cut -d= -f2- | sed 's/^"//; s/"$//'
}
DB_DATABASE=$(lerenv DB_DATABASE)
DB_USERNAME=$(lerenv DB_USERNAME)
DB_PASSWORD=$(lerenv DB_PASSWORD)
DB_HOST=$(lerenv DB_HOST)
DB_PORT=$(lerenv DB_PORT)
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"

# 1) Banco. A senha vai para um arquivo temporário com permissão restrita, não para a linha de comando.
cnf=$(mktemp)
trap 'rm -f "${cnf}"' EXIT
printf '[client]\nuser=%s\npassword=%s\nhost=%s\nport=%s\n' \
    "${DB_USERNAME}" "${DB_PASSWORD}" "${DB_HOST}" "${DB_PORT}" > "${cnf}"

destino_db="${BACKUP_DIR}/db-${DATA}.sql.gz"
if mysqldump --defaults-extra-file="${cnf}" --single-transaction --routines --triggers \
        "${DB_DATABASE}" 2>/dev/null | gzip > "${destino_db}" && gzip -t "${destino_db}" 2>/dev/null; then
    echo "banco: $(du -h "${destino_db}" | cut -f1)"
else
    alertar "Backup do banco falhou" "mysqldump não gerou um arquivo válido"
    rm -f "${destino_db}"
    falhas=$((falhas + 1))
fi

# 2) Arquivos enviados (o arquivo de credenciais de demonstração fica de fora)
destino_arq="${BACKUP_DIR}/arquivos-${DATA}.tar.gz"
if tar -czf "${destino_arq}" --exclude='demonstracao-credenciais.txt' \
        -C "${APP_DIR}/backend" storage/app 2>/dev/null; then
    echo "arquivos: $(du -h "${destino_arq}" | cut -f1)"
else
    alertar "Backup dos arquivos falhou" "tar retornou erro"
    falhas=$((falhas + 1))
fi

# 3) Cópia do .env: guarda a chave da aplicação e a senha do banco, por isso fica com permissão 600.
destino_env="${BACKUP_DIR}/env-${DATA}"
if cp "${ENV_FILE}" "${destino_env}"; then
    chmod 600 "${destino_env}"
else
    alertar "Backup do .env falhou" "não foi possível copiar ${ENV_FILE}"
    falhas=$((falhas + 1))
fi

# 4) Retenção: apaga o que passou do prazo
find "${BACKUP_DIR}" -type f \( -name 'db-*.sql.gz' -o -name 'arquivos-*.tar.gz' -o -name 'env-*' \) \
    -mtime +"${DIAS_RETENCAO}" -delete

if (( falhas > 0 )); then
    echo "$(date '+%F %T') backup com ${falhas} falha(s)"
    exit 1
fi
echo "$(date '+%F %T') backup concluído em ${BACKUP_DIR}"
exit 0
