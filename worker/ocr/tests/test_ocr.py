"""Testes do worker de OCR: regras do comando, texto por página, provedores, QR assinado e laço de pedidos.

O teste de integração roda o OCRmyPDF de verdade sobre um PDF gerado aqui; ele é pulado quando o
OCRmyPDF/Tesseract não estão instalados (ex.: estação Windows de desenvolvimento).
"""

from __future__ import annotations

import shutil
import tempfile
import unittest
from pathlib import Path
from types import SimpleNamespace

from acervium_ocr import comando, qr
from acervium_ocr.provedores import ModuloDesligado, OcrmypdfTesseract, PaddleOcrVl
from acervium_ocr.texto import paginas_do_sidecar
from acervium_ocr.worker import processar_pedido

from .pdf_exemplo import gerar


class ComandoTest(unittest.TestCase):
    def test_comando_base_segue_a_secao_8(self):
        c = comando.montar(Path("entrada.pdf"), Path("saida.pdf"), Path("volume.txt"))
        self.assertEqual(c[:3], ["ocrmypdf", "-l", "por"])
        for esperado in ["--output-type", "pdfa-2", "--rotate-pages", "--sidecar"]:
            self.assertIn(esperado, c)
        self.assertEqual(c[c.index("--optimize") + 1], "1")
        self.assertEqual(c[-2:], ["entrada.pdf", "saida.pdf"])

    def test_opcoes_que_alteram_a_imagem_ou_tem_perda_sao_recusadas(self):
        for proibida in (["--deskew"], ["--clean-final"], ["--jbig2-lossy"], ["--optimize", "3"], ["-O", "2"], ["--optimize=2"]):
            with self.subTest(proibida=proibida), self.assertRaises(comando.OpcaoProibida):
                comando.montar(Path("e.pdf"), Path("s.pdf"), Path("v.txt"), extras=proibida)


class TextoTest(unittest.TestCase):
    def test_sidecar_vira_uma_entrada_por_pagina(self):
        self.assertEqual(paginas_do_sidecar("Folha 1\n\fFolha 2\f\fFolha 4\n\f"), ["Folha 1", "Folha 2", "", "Folha 4"])

    def test_completa_paginas_sem_texto_ate_o_total_do_pdf(self):
        self.assertEqual(paginas_do_sidecar("A\fB\f", total_paginas=4), ["A", "B", "", ""])

    def test_recusa_sidecar_com_mais_paginas_que_o_pdf(self):
        with self.assertRaises(ValueError):
            paginas_do_sidecar("A\fB\fC\f", total_paginas=2)


class ProvedoresTest(unittest.TestCase):
    def test_provedor_padrao_le_o_sidecar_e_registra_o_motor(self):
        def executar_falso(cmd, **_):
            Path(cmd[cmd.index("--sidecar") + 1]).write_text("Contrato nº 14/2014\fMedições da obra\f", encoding="utf-8")
            return SimpleNamespace(returncode=0, stdout="", stderr="")

        r = OcrmypdfTesseract(executar=executar_falso).processar(Path("e.pdf"), Path("s.pdf"), total_paginas=2)
        self.assertEqual(r.paginas, ["Contrato nº 14/2014", "Medições da obra"])
        self.assertEqual(r.idioma, "por")
        self.assertIn("OCRmyPDF", r.motor)

    def test_erro_do_ocrmypdf_vira_excecao_com_a_mensagem(self):
        falha = lambda cmd, **_: SimpleNamespace(returncode=6, stdout="", stderr="arquivo corrompido")  # noqa: E731
        with self.assertRaisesRegex(RuntimeError, "arquivo corrompido"):
            OcrmypdfTesseract(executar=falha).processar(Path("e.pdf"), Path("s.pdf"))

    def test_pdf_que_ja_tem_texto_tenta_de_novo_com_skip_text_e_usa_o_texto_do_pdf(self):
        comandos = []

        def executar(c, **_):
            comandos.append(c)
            if "--skip-text" not in c:
                return SimpleNamespace(returncode=6, stdout="", stderr="TaggedPDFError: This PDF is marked as a Tagged PDF.")
            Path(c[c.index("--sidecar") + 1]).write_text("[OCR skipped on page(s) 1]\fTexto escaneado da folha 2\f", encoding="utf-8")
            return SimpleNamespace(returncode=0, stdout="", stderr="")

        lidas = []
        r = OcrmypdfTesseract(executar=executar, ler_texto=lambda pdf, i: lidas.append(i) or "Comunicado digital").processar(
            Path("e.pdf"), Path("s.pdf"), total_paginas=2)
        self.assertEqual(len(comandos), 2)
        self.assertIn("--skip-text", comandos[1])
        self.assertLess(comandos[1].index("--skip-text"), comandos[1].index("--"), "a opção vem antes do fim das opções")
        self.assertEqual(r.paginas, ["Comunicado digital", "Texto escaneado da folha 2"])
        self.assertTrue(r.nato_digital)
        self.assertEqual(lidas, [0])

    def test_paddle_e_opcional_e_vem_desligado(self):
        with self.assertRaises(ModuloDesligado):
            PaddleOcrVl().processar(Path("e.pdf"), Path("s.pdf"))


class QrTest(unittest.TestCase):
    CHAVE = b"chave-de-teste"
    PAYLOAD = {"t": "cx", "id": "CX-A001-ROS"}
    # Mesmo vetor do teste PHP (tests/Unit/QrAssinadoTest.php): os dois lados precisam gerar o mesmo token.
    TOKEN = "acv1.eyJ0IjoiY3giLCJpZCI6IkNYLUEwMDEtUk9TIn0.20395cb844904637"

    def test_assina_e_verifica(self):
        token = qr.assinar(self.PAYLOAD, self.CHAVE)
        self.assertEqual(qr.verificar(token, self.CHAVE), self.PAYLOAD)

    def test_vetor_compartilhado_com_o_laravel(self):
        self.assertEqual(qr.assinar(self.PAYLOAD, self.CHAVE), self.TOKEN)

    def test_qr_forjado_ou_de_outra_chave_e_recusado(self):
        token = qr.assinar(self.PAYLOAD, self.CHAVE)
        corpo_alterado = qr.assinar({"t": "cx", "id": "CX-Z999-ROS"}, self.CHAVE).split(".")[1]
        forjado = ".".join([token.split(".")[0], corpo_alterado, token.split(".")[2]])
        for invalido in (forjado, qr.assinar(self.PAYLOAD, b"outra-chave"), "acv1.xxx", "qualquer coisa"):
            with self.subTest(invalido=invalido), self.assertRaises(qr.QrInvalido):
                qr.verificar(invalido, self.CHAVE)


class WorkerTest(unittest.TestCase):
    def test_pedido_vira_resultado_com_uma_entrada_por_pagina(self):
        provedor = SimpleNamespace(processar=lambda e, s, i, t: SimpleNamespace(motor="teste", idioma=i, paginas=["a", "b"], saida=str(s), confiancas=[None, None], processado_em="2026-11-26T10:00:00+00:00"))
        r = processar_pedido({"versao": 1, "volume_id": 7, "entrada": "e.pdf", "saida": "s.pdf", "idioma": "por"}, provedor)
        self.assertTrue(r["ok"])
        self.assertEqual([p["ordem_no_pdf"] for p in r["paginas"]], [1, 2])

    def test_falha_nao_derruba_o_worker(self):
        r = processar_pedido({"versao": 99, "volume_id": 7})
        self.assertFalse(r["ok"])
        self.assertIn("Versão", r["erro"])


class SegurancaTest(unittest.TestCase):
    """Achados da revisão de segurança da Fase 4."""

    CHAVE = b"chave-ocr-de-teste-123"
    PEDIDO = {"volume_id": 7, "entrada": "/dados/bruto/7.pdf", "saida": "/dados/pdfa/7.pdf", "idioma": "por"}
    # Mesmos vetores do teste PHP (tests/Unit/AssinaturaOcrTest.php).
    ASSINATURA_PEDIDO = "542bae28d3e100bc65177ec9dcc7544447f19247b74b0b03c0de595d562228dc"
    ASSINATURA_RESULTADO = "8bc347935e2904bd368fc8f065749181df127f93c96a0f72214998a484c781b8"

    def test_vetores_compartilhados_com_o_laravel(self):
        from acervium_ocr.autenticidade import assinar_pedido, assinar_resultado
        self.assertEqual(assinar_pedido(self.PEDIDO, self.CHAVE)["assinatura"], self.ASSINATURA_PEDIDO)
        resultado = {"volume_id": 7, "ok": True, "paginas": [{"texto": "Folha um"}, {"texto": "Folha dois"}]}
        self.assertEqual(assinar_resultado(resultado, self.CHAVE)["assinatura"], self.ASSINATURA_RESULTADO)

    def test_injecao_de_opcao_e_recusada(self):
        for entrada in ("--plugin=/tmp/x.py", "-x"):
            with self.subTest(entrada=entrada), self.assertRaises(comando.OpcaoProibida):
                comando.montar(Path(entrada), Path("s.pdf"), Path("v.txt"))
        for extra in (["--plugin", "x.py"], ["--tesseract-config", "c"], ["--user-words", "w"]):
            with self.subTest(extra=extra), self.assertRaises(comando.OpcaoProibida):
                comando.montar(Path("e.pdf"), Path("s.pdf"), Path("v.txt"), extras=extra)
        with self.assertRaises(comando.OpcaoProibida):
            comando.montar(Path("e.pdf"), Path("s.pdf"), Path("v.txt"), idioma="por; rm")
        c = comando.montar(Path("e.pdf"), Path("s.pdf"), Path("v.txt"))
        self.assertEqual(c[-3:], ["--", "e.pdf", "s.pdf"], "-- separa opções dos caminhos")

    def test_pedido_sem_assinatura_ou_fora_das_pastas_e_recusado(self):
        from acervium_ocr.autenticidade import assinar_pedido
        provedor = SimpleNamespace(processar=lambda *a: self.fail("não devia processar"))
        with tempfile.TemporaryDirectory() as pasta:
            bruto, pdfa = Path(pasta, "bruto"), Path(pasta, "pdfa")
            bruto.mkdir(), pdfa.mkdir()
            raizes = (bruto, pdfa)
            base = {"versao": 1, "volume_id": 7, "entrada": str(bruto / "7.pdf"), "saida": str(pdfa / "7.pdf"), "idioma": "por"}

            sem_assinatura = processar_pedido(base, provedor, self.CHAVE, raizes)
            self.assertFalse(sem_assinatura["ok"])
            self.assertIn("assinatura", sem_assinatura["erro"])
            self.assertIn("assinatura", sem_assinatura, "Até a falha sai assinada.")

            fora = assinar_pedido({**base, "entrada": str(Path(pasta) / "outro.pdf")}, self.CHAVE)
            self.assertIn("fora da pasta", processar_pedido(fora, provedor, self.CHAVE, raizes)["erro"])

            # Caminho relativo à pasta de trabalho do worker: o resultado devolve a saída como foi pedida.
            from acervium_ocr.autenticidade import assinar_pedido as assinar
            import os
            antes = os.getcwd()
            os.chdir(pasta)
            try:
                gera = SimpleNamespace(processar=lambda e, s, i, t: SimpleNamespace(motor="teste", idioma=i, paginas=["a"], saida=str(s), confiancas=[None], processado_em="2026-12-18T10:00:00+00:00"))
                relativo = assinar({**base, "entrada": "bruto/7.pdf", "saida": "pdfa/8.pdf"}, self.CHAVE)
                r = processar_pedido(relativo, gera, self.CHAVE, raizes)
                self.assertTrue(r["ok"], r.get("erro"))
                self.assertEqual(r["saida"], "pdfa/8.pdf")
            finally:
                os.chdir(antes)

            (pdfa / "7.pdf").write_bytes(b"%PDF certificado")
            existente = assinar_pedido(base, self.CHAVE)
            self.assertIn("não é sobrescrito", processar_pedido(existente, provedor, self.CHAVE, raizes)["erro"])
            self.assertEqual((pdfa / "7.pdf").read_bytes(), b"%PDF certificado")

    def test_qr_com_assinatura_nao_ascii_e_recusado_sem_erro(self):
        token = qr.assinar({"t": "cx"}, b"chave-de-teste")
        with self.assertRaises(qr.QrInvalido):
            qr.verificar(token[:-2] + "çã", b"chave-de-teste")


@unittest.skipUnless(shutil.which("ocrmypdf") and shutil.which("tesseract"), "OCRmyPDF/Tesseract não instalados nesta máquina")
class IntegracaoOcrmypdfTest(unittest.TestCase):
    def test_pdf_gerado_no_teste_vira_pdfa_com_texto_por_pagina(self):
        with tempfile.TemporaryDirectory() as pasta:
            entrada = gerar(Path(pasta) / "entrada.pdf", ["Processo 0123/2014", "Medicoes da obra"])
            # O PDF gerado já tem texto: o OCRmyPDF recusa (código 6) e o provedor tenta de novo com --skip-text,
            # lendo o texto do próprio PDF (é o caminho do PDF que nasceu digital).
            r = OcrmypdfTesseract().processar(entrada, Path(pasta) / "saida.pdf", total_paginas=2)
            self.assertTrue((Path(pasta) / "saida.pdf").exists())
            self.assertEqual(len(r.paginas), 2)
            self.assertIn("0123/2014", r.paginas[0])
            self.assertIn("Medicoes", r.paginas[1])


if __name__ == "__main__":
    unittest.main()
