#!/usr/bin/env bash
# Envio de alertas do Acervium. Usado por verificar.sh e backup.sh (via "source").
#
# Configuração (variáveis de ambiente, definidas no cron ou no servidor):
#   ALERTA_WEBHOOK  URL que recebe POST com JSON {"text": "..."} (Slack, Teams ou ponte para Telegram).
#                   Vazia = não envia para fora; o alerta fica só no arquivo de log abaixo.
#   ALERTA_LOG      arquivo onde todo alerta é gravado (padrão /var/log/acervium-alertas.log).
#
# Um alerta nunca interrompe o script que o chamou.

alertar() {
    local titulo="$1"
    local detalhe="$2"
    local msg="[Acervium] ${titulo}: ${detalhe}"
    local log="${ALERTA_LOG:-/var/log/acervium-alertas.log}"

    echo "$(date '+%F %T') ${msg}" >> "${log}" 2>/dev/null || echo "$(date '+%F %T') ${msg}" >&2

    if [[ -n "${ALERTA_WEBHOOK:-}" ]]; then
        # Escapa barras e aspas do texto para caber em JSON simples.
        local json
        json=$(printf '%s' "${msg}" | sed 's/\\/\\\\/g; s/"/\\"/g')
        curl -s -m 10 -H 'Content-Type: application/json' \
            -d "{\"text\": \"${json}\"}" "${ALERTA_WEBHOOK}" >/dev/null 2>&1 || true
    fi
}
