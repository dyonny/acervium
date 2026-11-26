"""Texto por página (seção 8): a busca precisa apontar a folha.

O OCRmyPDF grava o --sidecar com as páginas separadas por quebra de página (form feed, \\f).
Página sem texto (ex.: planta ou verso digitalizado em branco) vira texto vazio, sem perder a posição.
"""

from __future__ import annotations


def paginas_do_sidecar(conteudo: str, total_paginas: int | None = None) -> list[str]:
    partes = conteudo.split("\f")
    # O sidecar termina com \f depois da última página; a parte vazia final não é página.
    if partes and partes[-1].strip() == "" and (total_paginas is None or len(partes) > total_paginas):
        partes = partes[:-1]
    paginas = [p.strip() for p in partes]
    if total_paginas is not None:
        if len(paginas) > total_paginas:
            raise ValueError(f"O sidecar tem {len(paginas)} páginas, mas o PDF tem {total_paginas}.")
        paginas += [""] * (total_paginas - len(paginas))
    return paginas
