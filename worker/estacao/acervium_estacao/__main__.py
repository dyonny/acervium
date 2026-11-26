"""python -m acervium_estacao: varre a pasta do scanner e sincroniza a cada ciclo.

Variáveis de ambiente (nunca no Git):
  ACERVIUM_ESTACAO_URL     endereço do servidor, ex.: https://acervium.exemplo.gov.br
  ACERVIUM_ESTACAO_CODIGO  código da estação (php artisan acervium:estacao-criar)
  ACERVIUM_ESTACAO_CHAVE   segredo da estação (mostrado uma vez pelo mesmo comando)
  ACERVIUM_ESTACAO_PASTA   pasta onde o scanner grava
  ACERVIUM_ESTACAO_DIARIO  arquivo SQLite do diário (padrão: diario-estacao.sqlite)
  ACERVIUM_ESTACAO_LOTE    código do lote em captura (opcional)
  ACERVIUM_ESTACAO_CICLO   segundos entre ciclos (padrão 30)
"""

from __future__ import annotations

import logging
import os
import sys
import time
from pathlib import Path

from .diario import Diario
from .envio import EnviadorHttp
from .estacao import sincronizar, varrer


def main() -> int:
    logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(message)s")
    faltando = [v for v in ("ACERVIUM_ESTACAO_URL", "ACERVIUM_ESTACAO_CODIGO", "ACERVIUM_ESTACAO_CHAVE", "ACERVIUM_ESTACAO_PASTA") if not os.environ.get(v)]
    if faltando:
        logging.error("Configure: %s", ", ".join(faltando))
        return 2
    pasta = Path(os.environ["ACERVIUM_ESTACAO_PASTA"])
    diario = Diario(os.environ.get("ACERVIUM_ESTACAO_DIARIO", "diario-estacao.sqlite"))
    enviador = EnviadorHttp(os.environ["ACERVIUM_ESTACAO_URL"], os.environ["ACERVIUM_ESTACAO_CODIGO"], os.environ["ACERVIUM_ESTACAO_CHAVE"])
    ciclo = int(os.environ.get("ACERVIUM_ESTACAO_CICLO", "30"))
    lote = os.environ.get("ACERVIUM_ESTACAO_LOTE") or None
    while True:
        novas = varrer(pasta, diario, lote)
        r = sincronizar(diario, enviador)
        logging.info("novas=%d enviados=%d recusados=%d sem_rede=%d diario=%s", len(novas), r["enviados"], r["recusados"], r["sem_rede"], diario.resumo())
        time.sleep(ciclo)


if __name__ == "__main__":
    sys.exit(main())
