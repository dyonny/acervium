"""Laço do worker: pedidos do Laravel no Redis → OCR → resultado no Redis.

Contrato (JSON):
  pedido    {"versao": 1, "volume_id": 12, "entrada": "/dados/bruto/12.pdf", "saida": "/dados/pdfa/12.pdf",
             "idioma": "por", "total_paginas": 230}
  resultado {"versao": 1, "volume_id": 12, "ok": true, "motor": "...", "idioma": "por", "saida": "...",
             "processado_em": "2026-11-26T10:00:00+00:00", "paginas": [{"ordem_no_pdf": 1, "texto": "...", "confianca": null}]}
  falha     {"versao": 1, "volume_id": 12, "ok": false, "erro": "mensagem"}

Paralelismo: um processo de OCR por núcleo (ACERVIUM_OCR_PARALELO; padrão = núcleos da CPU).
Variáveis: REDIS_URL, ACERVIUM_OCR_FILA_PEDIDOS, ACERVIUM_OCR_FILA_RESULTADOS, ACERVIUM_OCR_PARALELO.
"""

from __future__ import annotations

import json
import logging
import os
from concurrent.futures import ProcessPoolExecutor
from pathlib import Path

from .provedores import OcrmypdfTesseract

LOG = logging.getLogger("acervium.ocr")
FILA_PEDIDOS = os.environ.get("ACERVIUM_OCR_FILA_PEDIDOS", "acervium:ocr:pedidos")
FILA_RESULTADOS = os.environ.get("ACERVIUM_OCR_FILA_RESULTADOS", "acervium:ocr:resultados")


def processar_pedido(pedido: dict, provedor=None) -> dict:
    """Processa um pedido e devolve o resultado (nunca levanta: falha vira resultado com ok=false)."""
    volume = pedido.get("volume_id")
    try:
        if pedido.get("versao") != 1:
            raise ValueError("Versão de pedido desconhecida.")
        provedor = provedor or OcrmypdfTesseract()
        r = provedor.processar(Path(pedido["entrada"]), Path(pedido["saida"]), pedido.get("idioma", "por"), pedido.get("total_paginas"))
        return {
            "versao": 1, "volume_id": volume, "ok": True, "motor": r.motor, "idioma": r.idioma, "saida": r.saida,
            "processado_em": r.processado_em,
            "paginas": [{"ordem_no_pdf": i + 1, "texto": t, "confianca": (r.confiancas[i] if i < len(r.confiancas) else None)} for i, t in enumerate(r.paginas)],
        }
    except Exception as erro:  # noqa: BLE001 - o worker não pode parar por um volume ruim
        LOG.exception("Falha no OCR do volume %s", volume)
        return {"versao": 1, "volume_id": volume, "ok": False, "erro": str(erro)[:500]}


def executar(redis_url: str | None = None, paralelo: int | None = None) -> None:  # pragma: no cover - laço de produção
    import redis  # dependência só do serviço

    cliente = redis.Redis.from_url(redis_url or os.environ.get("REDIS_URL", "redis://127.0.0.1:6379/0"))
    paralelo = paralelo or int(os.environ.get("ACERVIUM_OCR_PARALELO", os.cpu_count() or 1))
    LOG.info("Worker de OCR iniciado: %s processos, fila %s", paralelo, FILA_PEDIDOS)
    with ProcessPoolExecutor(max_workers=paralelo) as pool:
        while True:
            item = cliente.blpop([FILA_PEDIDOS], timeout=5)
            if item is None:
                continue
            pedido = json.loads(item[1])
            futuro = pool.submit(processar_pedido, pedido)
            futuro.add_done_callback(lambda f: cliente.rpush(FILA_RESULTADOS, json.dumps(f.result(), ensure_ascii=False)))


if __name__ == "__main__":  # pragma: no cover
    logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(message)s")
    executar()
