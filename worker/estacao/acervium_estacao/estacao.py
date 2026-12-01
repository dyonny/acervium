"""Laço da estação: varrer a pasta do scanner e sincronizar com o servidor quando houver rede."""

from __future__ import annotations

from pathlib import Path
from typing import Protocol

from .diario import Captura, Diario
from .envio import Recusado, SemRede

EXTENSOES = {".pdf", ".tif", ".tiff"}


class Enviador(Protocol):
    def enviar(self, captura: Captura) -> dict: ...


def varrer(pasta: Path, diario: Diario, lote: str | None = None) -> list[Captura]:
    """Registra no diário os arquivos novos da pasta. Arquivo ainda sendo gravado (".parte") é ignorado."""
    novas = []
    for caminho in sorted(pasta.iterdir()):
        if caminho.is_file() and caminho.suffix.lower() in EXTENSOES and not caminho.name.endswith(".parte"):
            captura = diario.registrar(caminho, lote=lote)
            if captura:
                novas.append(captura)
    return novas


def sincronizar(diario: Diario, enviador: Enviador, limite: int = 50) -> dict[str, int]:
    """Envia os pendentes. Sem rede, para na primeira falha (tenta de novo no próximo ciclo)."""
    resultado = {"enviados": 0, "recusados": 0, "sem_rede": 0}
    for captura in diario.pendentes(limite):
        try:
            enviador.enviar(captura)
        except SemRede as e:
            diario.marcar_falha(captura.id_local, str(e))
            resultado["sem_rede"] += 1
            break
        except Recusado as e:
            diario.marcar_falha(captura.id_local, str(e), recusado=True)
            resultado["recusados"] += 1
            continue
        diario.marcar_enviado(captura.id_local)
        resultado["enviados"] += 1
    return resultado
