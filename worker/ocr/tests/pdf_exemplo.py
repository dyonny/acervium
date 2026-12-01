"""Gera PDFs de exemplo dentro do próprio teste (especificação, Fase 3): uma página por texto, fonte Helvetica.

Escrito à mão, sem bibliotecas, com a tabela xref calculada, para que o OCRmyPDF aceite o arquivo.
"""

from __future__ import annotations

from pathlib import Path


def _escapar(texto: str) -> str:
    return texto.replace("\\", "\\\\").replace("(", "\\(").replace(")", "\\)")


def gerar(caminho: Path, textos: list[str]) -> Path:
    objetos: list[bytes] = []
    n = len(textos)
    # 1 catálogo, 2 páginas, 3 fonte; depois, para cada página: página + conteúdo.
    kids = " ".join(f"{4 + 2 * i} 0 R" for i in range(n))
    objetos.append(b"<< /Type /Catalog /Pages 2 0 R >>")
    objetos.append(f"<< /Type /Pages /Kids [{kids}] /Count {n} >>".encode("ascii"))
    objetos.append(b"<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>")
    for i, texto in enumerate(textos):
        conteudo = f"BT /F1 18 Tf 72 720 Td ({_escapar(texto)}) Tj ET".encode("latin-1")
        objetos.append(
            f"<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 3 0 R >> >> /Contents {5 + 2 * i} 0 R >>".encode("ascii")
        )
        objetos.append(b"<< /Length " + str(len(conteudo)).encode("ascii") + b" >>\nstream\n" + conteudo + b"\nendstream")

    saida = bytearray(b"%PDF-1.4\n%\xe2\xe3\xcf\xd3\n")
    offsets = []
    for numero, corpo in enumerate(objetos, start=1):
        offsets.append(len(saida))
        saida += f"{numero} 0 obj\n".encode("ascii") + corpo + b"\nendobj\n"
    xref = len(saida)
    saida += f"xref\n0 {len(objetos) + 1}\n0000000000 65535 f \n".encode("ascii")
    for off in offsets:
        saida += f"{off:010d} 00000 n \n".encode("ascii")
    saida += f"trailer\n<< /Size {len(objetos) + 1} /Root 1 0 R >>\nstartxref\n{xref}\n%%EOF\n".encode("ascii")
    Path(caminho).write_bytes(bytes(saida))
    return Path(caminho)
