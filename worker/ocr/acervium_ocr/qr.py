"""QR das capas e separadores (seção 6): JSON curto assinado com HMAC-SHA256.

Formato: acv1.<json em base64url sem "=">.<16 dígitos hex = 8 primeiros bytes do HMAC do JSON>.
É o mesmo formato do protótipo e da classe App\\Support\\QrAssinado do Laravel; a chave vem do ambiente
(ACERVIUM_QR_CHAVE) e nunca é gravada no repositório. QR com assinatura inválida é recusado.
A leitura da imagem usa zbar/pyzbar, que é opcional (só a estação de captura precisa).
"""

from __future__ import annotations

import base64
import hashlib
import hmac
import json

PREFIXO = "acv1"


class QrInvalido(ValueError):
    """Conteúdo de QR com formato ou assinatura inválidos."""


def _b64(dados: bytes) -> str:
    return base64.urlsafe_b64encode(dados).decode("ascii").rstrip("=")


def _assinatura(json_bytes: bytes, chave: bytes) -> str:
    return hmac.new(chave, json_bytes, hashlib.sha256).digest()[:8].hex()


def assinar(payload: dict, chave: bytes) -> str:
    corpo = json.dumps(payload, separators=(",", ":"), ensure_ascii=False).encode("utf-8")
    return f"{PREFIXO}.{_b64(corpo)}.{_assinatura(corpo, chave)}"


def verificar(token: str, chave: bytes) -> dict:
    partes = token.strip().split(".")
    if len(partes) != 3 or partes[0] != PREFIXO:
        raise QrInvalido("Formato de QR desconhecido.")
    try:
        corpo = base64.urlsafe_b64decode(partes[1] + "=" * (-len(partes[1]) % 4))
    except (ValueError, base64.binascii.Error) as erro:  # type: ignore[attr-defined]
        raise QrInvalido("Conteúdo do QR ilegível.") from erro
    # Compara em bytes: assinatura com caractere não ASCII é recusada, não derruba a leitura.
    if not hmac.compare_digest(_assinatura(corpo, chave).encode("ascii"), partes[2].encode("utf-8", "replace")):
        raise QrInvalido("Assinatura do QR inválida: folha forjada ou de outro órgão.")
    try:
        payload = json.loads(corpo.decode("utf-8"))
    except (UnicodeDecodeError, json.JSONDecodeError) as erro:
        raise QrInvalido("Conteúdo do QR ilegível.") from erro
    if not isinstance(payload, dict) or "t" not in payload:
        raise QrInvalido("QR sem tipo.")
    return payload


def ler_imagem(caminho: str, chave: bytes) -> list[dict]:
    """Lê todos os QR de uma imagem (pyzbar) e devolve só os que têm assinatura válida."""
    from PIL import Image  # importação tardia: dependências opcionais
    from pyzbar.pyzbar import decode

    validos = []
    for simbolo in decode(Image.open(caminho)):
        try:
            validos.append(verificar(simbolo.data.decode("utf-8"), chave))
        except QrInvalido:
            continue
    return validos
