"""Autenticidade entre o Laravel e o worker (revisão de segurança, Fase 4).

Pedido e resultado de OCR levam um HMAC-SHA256 com a chave ACERVIUM_OCR_CHAVE, igual nos dois lados.
O texto assinado é uma linha canônica (não o JSON), para PHP e Python calcularem exatamente o mesmo valor:
  pedido:    "pedido|<volume_id>|<entrada>|<saida>|<idioma>"
  resultado: "resultado|<volume_id>|<1 ou 0>|<sha256 hex dos textos das páginas unidos por \\f>"
Mesmo algoritmo em backend/app/Servicos/Ocr/AssinaturaOcr.php.
"""

from __future__ import annotations

import hashlib
import hmac


class AssinaturaInvalida(ValueError):
    """Pedido ou resultado sem assinatura válida."""


def _hmac(texto: str, chave: bytes) -> str:
    return hmac.new(chave, texto.encode("utf-8"), hashlib.sha256).hexdigest()


def linha_pedido(p: dict) -> str:
    return f"pedido|{p.get('volume_id')}|{p.get('entrada')}|{p.get('saida')}|{p.get('idioma', 'por')}"


def linha_resultado(r: dict) -> str:
    textos = "\f".join(str(pg.get("texto", "")) for pg in r.get("paginas") or [])
    return f"resultado|{r.get('volume_id')}|{1 if r.get('ok') else 0}|{hashlib.sha256(textos.encode('utf-8')).hexdigest()}"


def assinar_resultado(r: dict, chave: bytes) -> dict:
    return {**r, "assinatura": _hmac(linha_resultado(r), chave)}


def verificar_pedido(p: dict, chave: bytes) -> None:
    recebida = str(p.get("assinatura", ""))
    if not hmac.compare_digest(_hmac(linha_pedido(p), chave).encode("ascii"), recebida.encode("utf-8", "replace")):
        raise AssinaturaInvalida("Pedido de OCR sem assinatura válida.")


def assinar_pedido(p: dict, chave: bytes) -> dict:
    """Usado nos testes para simular o Laravel."""
    return {**p, "assinatura": _hmac(linha_pedido(p), chave)}
