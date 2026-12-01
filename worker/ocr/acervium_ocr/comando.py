"""Monta o comando do OCRmyPDF conforme a seção 8 da especificação.

Regras que o código garante (e os testes conferem):
- PDF/A-2 pesquisável, português, giro de página inteira (--rotate-pages);
- só otimização sem perda (--optimize 1), como exige o Decreto 10.278;
- nunca --deskew, --clean-final, --optimize 2/3, --jbig2-lossy nem conversão com perda,
  porque alteram a imagem do original certificado;
- texto em arquivo lateral (--sidecar), com as páginas separadas por quebra de página (\\f).
"""

from __future__ import annotations

import re
from pathlib import Path

OPCOES_BASE = ["--output-type", "pdfa-2", "--rotate-pages", "--optimize", "1"]

PROIBIDAS = {
    "--deskew": "endireita a imagem e altera o original",
    "--clean-final": "limpa a imagem final e altera o original",
    "--jbig2-lossy": "compressão com perda",
    "--pdfa-image-compression": "pode converter para JPEG com perda",
    # Opções que carregam código ou arquivos de fora (revisão de segurança, Fase 4).
    "--plugin": "carrega código Python",
    "--tesseract-config": "lê arquivo de configuração arbitrário",
    "--user-words": "lê arquivo arbitrário",
    "--user-patterns": "lê arquivo arbitrário",
}

IDIOMA = re.compile(r"^[a-z]{3}(\+[a-z]{3})*$")


class OpcaoProibida(ValueError):
    """Opção que alteraria a imagem do original ou usaria compressão com perda."""


def validar_opcoes(opcoes: list[str]) -> None:
    for i, opcao in enumerate(opcoes):
        nome = opcao.split("=", 1)[0]
        if nome in PROIBIDAS:
            raise OpcaoProibida(f"{nome} não é permitido: {PROIBIDAS[nome]}.")
        if nome in ("--optimize", "-O"):
            valor = opcao.split("=", 1)[1] if "=" in opcao else (opcoes[i + 1] if i + 1 < len(opcoes) else "")
            if valor not in ("0", "1"):
                raise OpcaoProibida("Só --optimize 0 ou 1 (sem perda) são permitidos.")


def montar(entrada: Path, saida: Path, sidecar: Path, idioma: str = "por", extras: list[str] | None = None) -> list[str]:
    """Comando base por volume. `extras` passa pela mesma validação."""
    extras = list(extras or [])
    validar_opcoes(extras)
    if not IDIOMA.match(idioma):
        raise OpcaoProibida("Idioma inválido: use códigos de 3 letras, como por ou por+eng.")
    for caminho in (entrada, saida, sidecar):
        if str(caminho).startswith("-"):
            raise OpcaoProibida("Caminho não pode começar com hífen.")
    # "--" encerra as opções: entrada e saída nunca são lidas como opção do ocrmypdf.
    comando = ["ocrmypdf", "-l", idioma, *OPCOES_BASE, "--sidecar", str(sidecar), *extras, "--", str(entrada), str(saida)]
    validar_opcoes(comando)
    return comando
