"""Envio de uma captura ao servidor (POST /api/estacao/recebimentos), multipart, assinado com HMAC.

Distingue dois tipos de falha:
- SemRede: sem conexão, tempo esgotado ou erro 5xx/429. A captura continua pendente e será reenviada.
- Recusado: o servidor recusou (422, 4xx). Reenviar igual não adianta; a captura fica para alguém conferir.
"""

from __future__ import annotations

import json
import mimetypes
import uuid
import urllib.error
import urllib.parse
import urllib.request
from datetime import datetime, timezone
from pathlib import Path

from .assinatura import assinar
from .diario import Captura


class SemRede(Exception):
    pass


class Recusado(Exception):
    pass


class EnviadorHttp:
    def __init__(self, url: str, codigo: str, chave: str, timeout: float = 60.0):
        partes = urllib.parse.urlsplit(url)
        local = partes.scheme == "http" and partes.hostname in {"127.0.0.1", "localhost"}
        if partes.scheme != "https" and not local:
            raise ValueError("Use HTTPS para falar com o servidor (HTTP só para teste local).")
        self.url = url.rstrip("/") + "/api/estacao/recebimentos"
        self.codigo = codigo
        self.chave = chave
        self.timeout = timeout

    def campos(self, captura: Captura, momento: datetime | None = None) -> dict[str, str]:
        campos = {
            "estacao": self.codigo, "id_local": captura.id_local, "lote": captura.lote or "", "arquivo": captura.arquivo,
            "sha256": captura.sha256, "bytes": str(captura.bytes), "paginas": "" if captura.paginas is None else str(captura.paginas),
            "capturado_em": captura.capturado_em, "momento": (momento or datetime.now(timezone.utc)).isoformat(timespec="seconds"),
        }
        campos["assinatura"] = assinar(campos, self.chave)
        return campos

    def enviar(self, captura: Captura) -> dict:
        corpo, tipo = _multipart(self.campos(captura), Path(captura.caminho))
        pedido = urllib.request.Request(self.url, data=corpo, method="POST", headers={"Content-Type": tipo, "Accept": "application/json"})
        try:
            with urllib.request.urlopen(pedido, timeout=self.timeout) as resposta:
                dados = json.loads(resposta.read().decode("utf-8") or "{}")
        except urllib.error.HTTPError as e:
            mensagem = _mensagem(e)
            if e.code >= 500 or e.code == 429:
                raise SemRede(f"Servidor indisponível ({e.code}): {mensagem}") from e
            raise Recusado(f"Servidor recusou ({e.code}): {mensagem}") from e
        except (urllib.error.URLError, TimeoutError, ConnectionError, OSError) as e:
            raise SemRede(f"Sem conexão com o servidor: {e}") from e
        if dados.get("sha256") != captura.sha256:
            raise Recusado("O servidor confirmou um SHA-256 diferente do enviado.")
        return dados


def _mensagem(e: urllib.error.HTTPError) -> str:
    try:
        return json.loads(e.read().decode("utf-8")).get("message", "")
    except Exception:  # noqa: BLE001 - resposta sem JSON
        return ""


def _multipart(campos: dict[str, str], arquivo: Path) -> tuple[bytes, str]:
    fronteira = "acervium-" + uuid.uuid4().hex
    partes: list[bytes] = []
    for nome, valor in campos.items():
        partes.append(f'--{fronteira}\r\nContent-Disposition: form-data; name="{nome}"\r\n\r\n{valor}\r\n'.encode("utf-8"))
    tipo = mimetypes.guess_type(arquivo.name)[0] or "application/octet-stream"
    # O servidor ignora este nome (usa o campo "arquivo" e o SHA-256); ainda assim, sem aspas nem quebra de linha.
    nome = "".join(c for c in arquivo.name if c not in '"\r\n\\')
    partes.append(f'--{fronteira}\r\nContent-Disposition: form-data; name="conteudo"; filename="{nome}"\r\nContent-Type: {tipo}\r\n\r\n'.encode("utf-8"))
    partes.append(arquivo.read_bytes())
    partes.append(f"\r\n--{fronteira}--\r\n".encode("utf-8"))
    return b"".join(partes), f"multipart/form-data; boundary={fronteira}"
