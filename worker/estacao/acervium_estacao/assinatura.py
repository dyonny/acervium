"""Assinatura HMAC-SHA256 do envio da estação. Mesma linha canônica do servidor
(App\\Servicos\\Estacao\\ReceberDaEstacao::linhaCanonica); um vetor de teste é conferido nos dois lados.

    recebimento|<estação>|<id_local>|<lote>|<arquivo>|<sha256>|<bytes>|<páginas>|<capturado_em>|<momento>
"""

from __future__ import annotations

import hashlib
import hmac
from typing import Mapping

CAMPOS = ("estacao", "id_local", "lote", "arquivo", "sha256", "bytes", "paginas", "capturado_em", "momento")


def linha_canonica(campos: Mapping[str, object]) -> str:
    return "|".join(["recebimento", *("" if campos.get(c) is None else str(campos.get(c)) for c in CAMPOS)])


def assinar(campos: Mapping[str, object], chave: str) -> str:
    if not chave:
        raise ValueError("Chave da estação vazia: configure ACERVIUM_ESTACAO_CHAVE.")
    return hmac.new(chave.encode("utf-8"), linha_canonica(campos).encode("utf-8"), hashlib.sha256).hexdigest()
