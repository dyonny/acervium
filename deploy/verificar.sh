#!/usr/bin/env bash
# Verificação do Acervium. Rodar pelo cron a cada 10 minutos (ver deploy/README.md).
# Checa: páginas do site, espaço em disco, erros do dia no log e idade do último backup.
# Sai com código 1 se algo falhar, e envia alerta (ver alerta.sh).
#
# Para testar no seu computador:  VERIFICA_URL=http://127.0.0.1:8000 bash deploy/verificar.sh

set -uo pipefail

DIR="$(cd "$(dirname "$0")" && pwd)"
# shellcheck source=alerta.sh
source "$DIR/alerta.sh"

SITE="${SITE:-acervium.com.br}"
APP_DIR="${APP_DIR:-/var/www/acervium.com.br/app}"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/acervium}"
DISCO_MAX="${DISCO_MAX:-85}"
ERROS_MAX="${ERROS_MAX:-0}"
BACKUP_MAX_HORAS="${BACKUP_MAX_HORAS:-26}"

falhas=0

# 1) Páginas públicas e de entrada
for rota in / /entrar /apresentacao /privacidade /termos-lai; do
    if [[ -n "${VERIFICA_URL:-}" ]]; then
        codigo=$(curl -s -o /dev/null -m 15 -w '%{http_code}' "${VERIFICA_URL}${rota}")
    else
        codigo=$(curl -sk -o /dev/null -m 15 -w '%{http_code}' --resolve "${SITE}:443:127.0.0.1" "https://${SITE}${rota}")
    fi
    if [[ "${codigo}" != "200" ]]; then
        alertar "Página fora do ar" "${rota} respondeu ${codigo}"
        falhas=$((falhas + 1))
    fi
done

# 2) Espaço em disco (só quando o caminho da aplicação existe neste servidor)
if [[ -d "${APP_DIR}" ]]; then
    uso=$(df -P "${APP_DIR}" | awk 'NR==2{gsub("%","",$5); print $5}')
    if [[ -n "${uso}" ]] && (( uso >= DISCO_MAX )); then
        alertar "Disco cheio" "uso em ${uso}% (limite ${DISCO_MAX}%)"
        falhas=$((falhas + 1))
    fi
fi

# 3) Erros registrados hoje no log da aplicação
LOG="${APP_DIR}/backend/storage/logs/laravel.log"
if [[ -f "${LOG}" ]]; then
    hoje=$(date '+%Y-%m-%d')
    erros=$(grep "^\[${hoje}" "${LOG}" | grep -c '\.ERROR' || true)
    if (( erros > ERROS_MAX )); then
        alertar "Erros no sistema" "${erros} erro(s) hoje em laravel.log"
        falhas=$((falhas + 1))
    fi
fi

# 4) Backup recente
ultimo=$(ls -1t "${BACKUP_DIR}"/db-*.sql.gz 2>/dev/null | head -1 || true)
if [[ -z "${ultimo}" ]]; then
    alertar "Backup ausente" "nenhum backup do banco em ${BACKUP_DIR}"
    falhas=$((falhas + 1))
else
    idade_horas=$(( ( $(date +%s) - $(stat -c %Y "${ultimo}") ) / 3600 ))
    if (( idade_horas > BACKUP_MAX_HORAS )); then
        alertar "Backup atrasado" "último backup há ${idade_horas} h"
        falhas=$((falhas + 1))
    fi
fi

if (( falhas > 0 )); then
    echo "$(date '+%F %T') verificação com ${falhas} falha(s)"
    exit 1
fi
echo "$(date '+%F %T') verificação ok"
exit 0
