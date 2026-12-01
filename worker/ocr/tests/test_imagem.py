"""Medidas de imagem do controle automático (seção 13, item 2) e dHash de duplicatas (item 5).

As páginas são desenhadas aqui com o Pillow: linhas de "texto" pretas sobre branco, com inclinação conhecida.
"""

from __future__ import annotations

import tempfile
import unittest
from pathlib import Path

try:
    from PIL import Image, ImageDraw
except ImportError:  # pragma: no cover
    Image = None

from acervium_ocr import imagem as med


def pagina(angulo: float = 0.0, largura: int = 1240, altura: int = 1754) -> "Image.Image":
    """Folha A4 a 150 dpi com 30 linhas de texto simuladas, girada de `angulo` graus."""
    img = Image.new("L", (largura, altura), 255)
    d = ImageDraw.Draw(img)
    for i in range(30):
        y = 120 + i * 50
        comprimento = 900 - (i * 37) % 300
        d.rectangle([120, y, 120 + comprimento, y + 14], fill=0)
    return img.rotate(angulo, resample=Image.Resampling.BICUBIC, expand=False, fillcolor=255)


@unittest.skipIf(Image is None, "Pillow não instalado")
class ImagemTest(unittest.TestCase):
    def test_inclinacao_estimada_dentro_de_meio_grau(self):
        for angulo in (0.0, 1.5, -3.0, 6.0):
            with self.subTest(angulo=angulo):
                self.assertAlmostEqual(med.inclinacao(pagina(angulo)), angulo, delta=0.5)

    def test_fracao_de_tinta_separa_pagina_em_branco(self):
        self.assertGreater(med.fracao_tinta(pagina()), 0.05)
        self.assertLess(med.fracao_tinta(Image.new("L", (1240, 1754), 255)), 0.002)

    def test_dhash_igual_para_a_mesma_pagina_e_distante_para_outra(self):
        a = med.dhash(pagina())
        self.assertRegex(a, r"^[0-9a-f]{16}$")
        self.assertEqual(a, med.dhash(pagina()))
        self.assertLessEqual(med.distancia(a, med.dhash(pagina().resize((1000, 1414)))), 3, "Mesma página em outra resolução.")
        outra = Image.new("L", (1240, 1754), 255)
        ImageDraw.Draw(outra).ellipse([200, 300, 1000, 1400], fill=0)
        self.assertGreater(med.distancia(a, med.dhash(outra)), 10)

    def test_medir_arquivo_tiff_de_varias_paginas_com_dpi_do_scanner(self):
        with tempfile.TemporaryDirectory() as pasta:
            caminho = Path(pasta) / "caixa.tif"
            pagina().save(caminho, save_all=True, append_images=[pagina(4.0), Image.new("L", (1240, 1754), 255)], dpi=(300, 300))
            medidas = med.medir_arquivo(caminho)
        self.assertEqual(sorted(medidas), [1, 2, 3])
        self.assertEqual(medidas[1]["dpi"], 300)
        self.assertEqual(medidas[1]["largura_px"], 1240)
        self.assertAlmostEqual(medidas[2]["inclinacao"], 4.0, delta=0.5)
        self.assertLess(medidas[3]["tinta"], 0.002)
        self.assertEqual(set(medidas[1]), {"dpi", "inclinacao", "tinta", "largura_px", "altura_px", "dhash"}, "Mesmos campos que o servidor valida.")


if __name__ == "__main__":
    unittest.main()
