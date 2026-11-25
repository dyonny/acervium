#!/usr/bin/env bash
# Teste de restauração: restaura o backup mais recente do banco num banco TEMPORÁRIO e confere os dados.
# Não altera o banco de produção. Rodar no servidor, com sudo (acesso root ao MySQL).
# Recomendado uma vez por mês, para ter certeza de que o backup serve.

set -euo pipefail

BACKUP_DIR="${BACKUP_DIR:-/var/backups/acervium}"
BANCO_TESTE="acervium_restore_teste"

ultimo=$(ls -1t "${BACKUP_DIR}"/db-*.sql.gz 2>/dev/null | head -1 || true)
if [[ -z "${ultimo}" ]]; then
    echo "Nenhum backup encontrado em ${BACKUP_DIR}." >&2
    exit 1
fi

echo "Restaurando $(basename "${ultimo}") em ${BANCO_TESTE}..."
sudo mysql -e "DROP DATABASE IF EXISTS ${BANCO_TESTE}; CREATE DATABASE ${BANCO_TESTE};"

# Garante que o banco temporário é apagado mesmo se algo falhar no meio.
trap 'sudo mysql -e "DROP DATABASE IF EXISTS ${BANCO_TESTE};" >/dev/null 2>&1 || true' EXIT

gunzip -c "${ultimo}" | sudo mysql "${BANCO_TESTE}"

usuarios=$(sudo mysql -N -e "SELECT COUNT(*) FROM ${BANCO_TESTE}.users;")
documentos=$(sudo mysql -N -e "SELECT COUNT(*) FROM ${BANCO_TESTE}.documentos;")
auditoria=$(sudo mysql -N -e "SELECT COUNT(*) FROM ${BANCO_TESTE}.auditoria;")

if (( usuarios == 0 || documentos == 0 )); then
    echo "Restauração suspeita: ${usuarios} usuários e ${documentos} documentos." >&2
    exit 1
fi

echo "Restauração ok: ${usuarios} usuários, ${documentos} documentos, ${auditoria} registros de auditoria."
