"""Medidas de cada página escaneada para o controle automático de imagem (especificação, seção 13, item 2)
e para a detecção de duplicatas (item 5).

Para cada página: resolução (dpi), inclinação estimada em graus, fração de tinta, tamanho em pixels e dHash
de 64 bits. O worker mede; quem decide é o servidor (App\\Servicos\\Captura\\ControleImagem), pelos padrões
do Decreto 10.278, Anexo I. Nada aqui altera a imagem original: a medição usa uma cópia reduzida na memória.

Depende do Pillow (já usado pela leitura de QR). Uso:

    from acervium_ocr.imagem import medir_arquivo
    medidas = medir_arquivo("caixa-12.tif")   # {1: {...}, 2: {...}} por ordem no arquivo
"""

from __future__ import annotations

from pathlib import Path
from typing import Any

try:  # Pillow é opcional na instalação mínima do worker.
    from PIL import Image, ImageOps, ImageSequence
except ImportError:  # pragma: no cover
    Image = None  # type: ignore[assignment]

LIMIAR_TINTA = 128
"""Pixel com cinza abaixo disto conta como tinta."""

ANGULO_MAXIMO = 8.0
PASSO_ANGULO = 0.25
LADO_ANALISE = 600
"""A inclinação é estimada numa cópia reduzida a este lado maior, para ser rápida."""


def _exigir_pillow() -> None:
    if Image is None:  # pragma: no cover
        raise RuntimeError("Pillow não está instalado: pip install Pillow")


def dhash(imagem: "Image.Image") -> str:
    """dHash de 64 bits: compara cada pixel com o vizinho da direita numa miniatura 9×8 em cinza."""
    _exigir_pillow()
    mini = ImageOps.grayscale(imagem).resize((9, 8), Image.Resampling.LANCZOS)
    px = mini.tobytes()  # modo "L": um byte por pixel
    bits = 0
    for linha in range(8):
        for coluna in range(8):
            esquerda = px[linha * 9 + coluna]
            direita = px[linha * 9 + coluna + 1]
            bits = (bits << 1) | (1 if esquerda > direita else 0)
    return f"{bits:016x}"


def distancia(a: str, b: str) -> int:
    """Distância de Hamming entre dois dHash (mesma conta do servidor)."""
    return bin(int(a, 16) ^ int(b, 16)).count("1")


def fracao_tinta(imagem: "Image.Image") -> float:
    cinza = ImageOps.grayscale(imagem)
    hist = cinza.histogram()
    escuros = sum(hist[:LIMIAR_TINTA])
    return escuros / max(1, cinza.width * cinza.height)


def inclinacao(imagem: "Image.Image") -> float:
    """Estima a inclinação das linhas de texto em graus (positivo = girada no sentido anti-horário).

    Perfil de projeção: gira a cópia binarizada em vários ângulos e escolhe o que deixa as linhas mais
    "nítidas" (maior variância da soma de tinta por linha de pixels). Método clássico, sem dependências.
    """
    _exigir_pillow()
    cinza = ImageOps.grayscale(imagem)
    escala = LADO_ANALISE / max(cinza.size)
    if escala < 1:
        cinza = cinza.resize((max(1, int(cinza.width * escala)), max(1, int(cinza.height * escala))), Image.Resampling.BILINEAR)
    # Tinta vira 255 e fundo 0, para a rotação preencher as bordas com "sem tinta".
    binaria = cinza.point(lambda v: 255 if v < LIMIAR_TINTA else 0, mode="L")

    def nitidez(angulo: float) -> float:
        girada = binaria.rotate(angulo, resample=Image.Resampling.NEAREST, expand=False, fillcolor=0)
        largura = girada.width
        dados = girada.tobytes()
        somas = [sum(dados[i:i + largura]) for i in range(0, len(dados), largura)]
        media = sum(somas) / len(somas)
        return sum((s - media) ** 2 for s in somas)

    melhor, melhor_valor = 0.0, -1.0
    passos = int(ANGULO_MAXIMO / PASSO_ANGULO)
    for i in range(-passos, passos + 1):
        angulo = i * PASSO_ANGULO
        valor = nitidez(angulo)
        if valor > melhor_valor:
            melhor, melhor_valor = angulo, valor
    # Girar de "melhor" endireita a página; logo a página estava inclinada de −melhor.
    return round(-melhor, 2)


def medir(imagem: "Image.Image", dpi_informado: int | None = None) -> dict[str, Any]:
    """Medidas de uma página. O dpi vem do arquivo (metadado do scanner) ou do parâmetro."""
    _exigir_pillow()
    dpi = dpi_informado
    if dpi is None:
        info = imagem.info.get("dpi")
        if info:
            dpi = int(round(float(info[0])))
    return {
        "dpi": dpi,
        "inclinacao": inclinacao(imagem),
        "tinta": round(fracao_tinta(imagem), 5),
        "largura_px": imagem.width,
        "altura_px": imagem.height,
        "dhash": dhash(imagem),
    }


def medir_arquivo(caminho: str | Path, dpi_informado: int | None = None) -> dict[int, dict[str, Any]]:
    """Mede todas as páginas de um TIFF (ou imagem simples). Chave = ordem no arquivo, a partir de 1."""
    _exigir_pillow()
    resultado: dict[int, dict[str, Any]] = {}
    with Image.open(caminho) as arquivo:
        for ordem, quadro in enumerate(ImageSequence.Iterator(arquivo), start=1):
            pagina = quadro.copy()
            pagina.info = dict(arquivo.info) | dict(quadro.info)
            resultado[ordem] = medir(pagina, dpi_informado)
    return resultado
