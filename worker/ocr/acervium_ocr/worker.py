"""Laço do worker: pedidos do Laravel no Redis → OCR → resultado no Redis.

Contrato (JSON):
  pedido    {"versao": 1, "volume_id": 12, "entrada": "/dados/bruto/12.pdf", "saida": "/dados/pdfa/12.pdf",
             "idioma": "por", "total_paginas": 230, "assinatura": "<hmac>"}
  resultado {"versao": 1, "volume_id": 12, "ok": true, "motor": "...", "idioma": "por", "saida": "...",
             "processado_em": "2026-11-26T10:00:00+00:00", "paginas": [{"ordem_no_pdf": 1, "texto": "...", "confianca": null}],
             "assinatura": "<hmac>"}
  falha     {"versao": 1, "volume_id": 12, "ok": false, "erro": "mensagem", "assinatura": "<hmac>"}

Segurança (revisão da Fase 4): pedido sem assinatura válida é recusado; entrada e saída precisam estar
dentro das pastas configuradas; a saída não pode existir (o PDF/A certificado nunca é sobrescrito);
mensagem malformada é descartada sem derrubar o laço.

Paralelismo: um processo de OCR por núcleo (ACERVIUM_OCR_PARALELO; padrão = núcleos da CPU).
Variáveis obrigatórias: ACERVIUM_OCR_CHAVE, ACERVIUM_OCR_RAIZ_ENTRADA, ACERVIUM_OCR_RAIZ_SAIDA.
Outras: REDIS_URL (com senha), ACERVIUM_OCR_FILA_PEDIDOS, ACERVIUM_OCR_FILA_RESULTADOS.
"""

from __future__ import annotations

import json
import logging
import os
from concurrent.futures import ProcessPoolExecutor
from pathlib import Path

from .autenticidade import AssinaturaInvalida, assinar_resultado, verificar_pedido
from .provedores import OcrmypdfTesseract

LOG = logging.getLogger("acervium.ocr")
FILA_PEDIDOS = os.environ.get("ACERVIUM_OCR_FILA_PEDIDOS", "acervium:ocr:pedidos")
FILA_RESULTADOS = os.environ.get("ACERVIUM_OCR_FILA_RESULTADOS", "acervium:ocr:resultados")


class PedidoRecusado(ValueError):
    """Pedido fora das regras: caminho fora das pastas, saída existente etc."""


def _dentro(caminho: str, raiz: Path) -> Path:
    if not isinstance(caminho, str) or not caminho or caminho.startswith("-"):
        raise PedidoRecusado("Caminho inválido.")
    resolvido = Path(caminho).resolve()
    if not resolvido.is_relative_to(raiz.resolve()):
        raise PedidoRecusado("Caminho fora da pasta permitida.")
    return resolvido


def processar_pedido(pedido: dict, provedor=None, chave: bytes | None = None, raizes: tuple[Path, Path] | None = None) -> dict:
    """Processa um pedido e devolve o resultado (nunca levanta: falha vira resultado com ok=false).

    `chave` e `raizes` são obrigatórios no serviço (ver executar); os testes de unidade podem omiti-los.
    """
    volume = pedido.get("volume_id") if isinstance(pedido, dict) else None
    try:
        if not isinstance(pedido, dict) or pedido.get("versao") != 1:
            raise PedidoRecusado("Versão de pedido desconhecida.")
        if chave is not None:
            verificar_pedido(pedido, chave)
        entrada, saida = Path(str(pedido["entrada"])), Path(str(pedido["saida"]))
        if raizes is not None:
            entrada, saida = _dentro(pedido["entrada"], raizes[0]), _dentro(pedido["saida"], raizes[1])
            if saida.exists():
                raise PedidoRecusado("A saída já existe: o PDF/A não é sobrescrito.")
        provedor = provedor or OcrmypdfTesseract()
        r = provedor.processar(entrada, saida, pedido.get("idioma", "por"), pedido.get("total_paginas"))
        resultado = {
            # Devolve a saída como foi pedida (não o caminho resolvido): o Laravel só aceita o PDF/A no caminho que ele pediu.
            "versao": 1, "volume_id": volume, "ok": True, "motor": r.motor, "idioma": r.idioma, "saida": str(pedido["saida"]),
            "processado_em": r.processado_em,
            "nato_digital": bool(getattr(r, "nato_digital", False)),
            "paginas": [{"ordem_no_pdf": i + 1, "texto": t, "confianca": (r.confiancas[i] if i < len(r.confiancas) else None)} for i, t in enumerate(r.paginas)],
        }
    except (PedidoRecusado, AssinaturaInvalida) as erro:
        LOG.warning("Pedido de OCR recusado (volume %s): %s", volume, erro)
        resultado = {"versao": 1, "volume_id": volume, "ok": False, "erro": str(erro)[:500]}
    except Exception as erro:  # noqa: BLE001 - o worker não pode parar por um volume ruim
        LOG.exception("Falha no OCR do volume %s", volume)
        resultado = {"versao": 1, "volume_id": volume, "ok": False, "erro": str(erro)[:500]}
    return assinar_resultado(resultado, chave) if chave is not None else resultado


def _config_obrigatoria() -> tuple[bytes, tuple[Path, Path]]:  # pragma: no cover - leitura de ambiente
    chave = os.environ.get("ACERVIUM_OCR_CHAVE", "")
    entrada, saida = os.environ.get("ACERVIUM_OCR_RAIZ_ENTRADA"), os.environ.get("ACERVIUM_OCR_RAIZ_SAIDA")
    if len(chave) < 16 or not entrada or not saida:
        raise SystemExit("Configure ACERVIUM_OCR_CHAVE (16+ caracteres), ACERVIUM_OCR_RAIZ_ENTRADA e ACERVIUM_OCR_RAIZ_SAIDA.")
    return chave.encode("utf-8"), (Path(entrada), Path(saida))


def executar(redis_url: str | None = None, paralelo: int | None = None) -> None:  # pragma: no cover - laço de produção
    import redis  # dependência só do serviço

    chave, raizes = _config_obrigatoria()
    cliente = redis.Redis.from_url(redis_url or os.environ.get("REDIS_URL", "redis://127.0.0.1:6379/0"))
    paralelo = paralelo or int(os.environ.get("ACERVIUM_OCR_PARALELO", os.cpu_count() or 1))
    LOG.info("Worker de OCR iniciado: %s processos, fila %s", paralelo, FILA_PEDIDOS)

    def devolver(futuro):
        try:
            cliente.rpush(FILA_RESULTADOS, json.dumps(futuro.result(), ensure_ascii=False))
        except Exception:  # noqa: BLE001
            LOG.exception("Não foi possível devolver um resultado de OCR")

    with ProcessPoolExecutor(max_workers=paralelo) as pool:
        while True:
            item = cliente.blpop([FILA_PEDIDOS], timeout=5)
            if item is None:
                continue
            try:
                pedido = json.loads(item[1])
            except (ValueError, TypeError):
                LOG.warning("Mensagem malformada descartada da fila de pedidos")
                continue
            pool.submit(processar_pedido, pedido, None, chave, raizes).add_done_callback(devolver)


if __name__ == "__main__":  # pragma: no cover
    logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(message)s")
    executar()
