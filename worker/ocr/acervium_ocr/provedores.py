"""Provedores de OCR intercambiáveis (seção 8): trocar o motor não mexe no pipeline.

- OcrmypdfTesseract: padrão e obrigatório (D2), CPU, custo zero por página.
- PaddleOcrVl: módulo opcional, desligado por padrão, para páginas difíceis em GPU no servidor próprio.
Módulos que enviariam dados para fora (classificação por API, leitura por imagem) não são provedores de OCR
e ficam no Laravel, atrás da política "nunca sai do servidor".
"""

from __future__ import annotations

import re
import subprocess
import tempfile
from abc import ABC, abstractmethod
from dataclasses import dataclass, field
from datetime import datetime, timezone
from pathlib import Path

from . import comando as cmd
from .texto import paginas_do_sidecar


class ModuloDesligado(RuntimeError):
    """O módulo opcional não está ligado para este órgão."""


@dataclass
class ResultadoOcr:
    motor: str
    idioma: str
    paginas: list[str]
    saida: str
    confiancas: list[float | None] = field(default_factory=list)
    nato_digital: bool = False  # o PDF já tinha texto (exportado de editor): não é cópia de papel
    processado_em: str = field(default_factory=lambda: datetime.now(timezone.utc).isoformat(timespec="seconds"))


class ProvedorOcr(ABC):
    nome = "abstrato"

    @abstractmethod
    def processar(self, entrada: Path, saida: Path, idioma: str = "por", total_paginas: int | None = None) -> ResultadoOcr:
        """Gera o PDF/A pesquisável em `saida` e devolve o texto de cada página, na ordem do PDF."""


def _versao(programa: list[str]) -> str:
    try:
        saida = subprocess.run(programa, capture_output=True, text=True, timeout=30, check=False)
    except (OSError, subprocess.TimeoutExpired):
        return "desconhecida"
    linha = (saida.stdout or saida.stderr).strip().splitlines()
    return linha[0].strip() if linha else "desconhecida"


class OcrmypdfTesseract(ProvedorOcr):
    """Motor adotado: OCRmyPDF + Tesseract. Registra versões, idioma e data para a auditoria."""

    nome = "ocrmypdf-tesseract"

    # Código 6 do OCRmyPDF: o PDF já tem texto (nasceu digital, ex.: exportado do Word) ou é "tagged".
    JA_TEM_TEXTO = 6
    PULADA = re.compile(r"^\[OCR skipped on page", re.IGNORECASE)

    def __init__(self, executar=subprocess.run, timeout: int = 3600, ler_texto=None):
        self._executar = executar
        self._timeout = timeout
        self._ler_texto = ler_texto or _texto_embutido

    def motor(self) -> str:
        return f"OCRmyPDF {_versao(['ocrmypdf', '--version'])} + {_versao(['tesseract', '--version'])}"

    def processar(self, entrada: Path, saida: Path, idioma: str = "por", total_paginas: int | None = None) -> ResultadoOcr:
        with tempfile.TemporaryDirectory(prefix="acervium-ocr-") as pasta:
            sidecar = Path(pasta) / "volume.txt"
            comando = cmd.montar(Path(entrada), Path(saida), sidecar, idioma)
            resultado = self._executar(comando, capture_output=True, text=True, timeout=self._timeout, check=False)
            digital = resultado.returncode == self.JA_TEM_TEXTO
            if digital:
                # PDF nascido digital: não refaz o OCR das páginas que já têm texto (--skip-text); as páginas
                # escaneadas no meio dele continuam passando pelo OCR. A imagem e o texto originais não mudam.
                Path(saida).unlink(missing_ok=True)
                comando = cmd.montar(Path(entrada), Path(saida), sidecar, idioma, extras=["--skip-text"])
                resultado = self._executar(comando, capture_output=True, text=True, timeout=self._timeout, check=False)
            if resultado.returncode != 0:
                raise RuntimeError(f"OCRmyPDF terminou com erro {resultado.returncode}: {(resultado.stderr or '').strip()[-500:]}")
            paginas = paginas_do_sidecar(sidecar.read_text(encoding="utf-8"), total_paginas)
            if digital:
                # No sidecar, a página pulada vem como "[OCR skipped on page(s) N]": o texto vem do próprio PDF.
                paginas = [self._ler_texto(Path(entrada), i) if (not t or self.PULADA.match(t)) else t for i, t in enumerate(paginas)]
        # O sidecar não traz confiança; o Laravel grava nulo e a conferência trata como "a confirmar".
        return ResultadoOcr(motor=self.motor(), idioma=idioma, paginas=paginas, saida=str(saida), confiancas=[None] * len(paginas), nato_digital=digital)


def _texto_embutido(pdf: Path, indice: int) -> str:
    """Texto que o PDF já traz na página (índice a partir de 0). pdfminer vem junto com o OCRmyPDF."""
    from pdfminer.high_level import extract_text

    try:
        return extract_text(str(pdf), page_numbers=[indice]).strip()
    except Exception:  # noqa: BLE001 - página ilegível vira texto vazio, sem derrubar o volume
        return ""


class PaddleOcrVl(ProvedorOcr):
    """Módulo opcional (GPU local). Desligado por padrão; só roda com ligado=True vindo da configuração do órgão."""

    nome = "paddleocr-vl"

    def __init__(self, ligado: bool = False):
        self.ligado = ligado

    def processar(self, entrada: Path, saida: Path, idioma: str = "por", total_paginas: int | None = None) -> ResultadoOcr:
        if not self.ligado:
            raise ModuloDesligado("O módulo PaddleOCR-VL está desligado para este órgão.")
        raise NotImplementedError("PaddleOCR-VL: integração prevista, ainda não instalada neste servidor.")


PROVEDORES = {OcrmypdfTesseract.nome: OcrmypdfTesseract, PaddleOcrVl.nome: PaddleOcrVl}
