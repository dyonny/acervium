"""Testes da estação sem internet (seção 13, item 12): assinatura igual à do servidor, diário local,
varredura da pasta, sincronização que sobrevive à falta de rede e envio HTTP multipart.
"""

from __future__ import annotations

import hashlib
import json
import tempfile
import threading
import unittest
from email.parser import BytesParser
from email.policy import default
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path

from acervium_estacao.assinatura import assinar, linha_canonica
from acervium_estacao.diario import Diario
from acervium_estacao.envio import EnviadorHttp, Recusado, SemRede
from acervium_estacao.estacao import sincronizar, varrer

CHAVE = "chave-estacao-de-teste"


class AssinaturaTest(unittest.TestCase):
    def test_mesmo_vetor_do_servidor_php(self):
        campos = {"estacao": "EST-TESTE-01", "id_local": "0f8b1c2e-0000-4000-8000-000000000001", "lote": "LT-2026-0001", "arquivo": "caixa-12.pdf",
                  "sha256": "ab" * 32, "bytes": "2048", "paginas": "12", "capturado_em": "2026-11-26T09:00:00-03:00", "momento": "2026-11-26T12:00:00+00:00"}
        self.assertEqual(linha_canonica(campos).split("|")[0], "recebimento")
        # Mesmo valor de backend/tests/Feature/EstacaoTest.php
        self.assertEqual(assinar(campos, CHAVE), "522481301fe549d4defc3aee662a2fee102aae4d6cef33793b31bf15074326af")
        with self.assertRaises(ValueError):
            assinar(campos, "")


class Base(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.pasta = Path(self.tmp.name) / "scanner"
        self.pasta.mkdir()
        self.diario = Diario(Path(self.tmp.name) / "diario.sqlite")

    def tearDown(self):
        self.diario.fechar()
        self.tmp.cleanup()

    def arquivo(self, nome: str, conteudo: bytes) -> Path:
        caminho = self.pasta / nome
        caminho.write_bytes(conteudo)
        return caminho


class DiarioTest(Base):
    def test_varrer_registra_so_o_que_e_novo_e_aceito(self):
        self.arquivo("caixa-1.pdf", b"%PDF-1.4 um")
        self.arquivo("caixa-2.TIF", b"II*\x00 dois")
        self.arquivo("caixa-3.pdf.parte", b"gravando")
        self.arquivo("leia-me.txt", b"nao")
        novas = varrer(self.pasta, self.diario, lote="LT-2026-0005")
        self.assertEqual([c.arquivo for c in novas], ["caixa-1.pdf", "caixa-2.TIF"])
        self.assertEqual(novas[0].sha256, hashlib.sha256(b"%PDF-1.4 um").hexdigest())
        self.assertEqual(novas[0].lote, "LT-2026-0005")
        # Mesmo conteúdo com outro nome não entra duas vezes.
        self.arquivo("copia.pdf", b"%PDF-1.4 um")
        self.assertEqual(varrer(self.pasta, self.diario), [])
        self.assertEqual(self.diario.resumo(), {"pendente": 2})


class FalsoEnviador:
    def __init__(self):
        self.online = False
        self.recusar = set()
        self.recebidos = []

    def enviar(self, captura):
        if not self.online:
            raise SemRede("sem rede")
        if captura.arquivo in self.recusar:
            raise Recusado("assinatura inválida")
        self.recebidos.append(captura.id_local)
        return {"sha256": captura.sha256}


class SincronizarTest(Base):
    def test_sem_rede_nada_se_perde_e_volta_a_enviar_depois(self):
        for i in range(3):
            self.arquivo(f"caixa-{i}.pdf", f"%PDF conteúdo {i}".encode())
        varrer(self.pasta, self.diario)
        falso = FalsoEnviador()

        self.assertEqual(sincronizar(self.diario, falso), {"enviados": 0, "recusados": 0, "sem_rede": 1})
        self.assertEqual(self.diario.resumo(), {"pendente": 3})

        falso.online = True
        falso.recusar = {"caixa-1.pdf"}
        self.assertEqual(sincronizar(self.diario, falso), {"enviados": 2, "recusados": 1, "sem_rede": 0})
        self.assertEqual(self.diario.resumo(), {"enviado": 2, "recusado": 1})
        self.assertEqual(sincronizar(self.diario, falso), {"enviados": 0, "recusados": 0, "sem_rede": 0}, "Recusado fica para alguém conferir.")
        self.assertTrue(all(p.exists() for p in self.pasta.iterdir()), "Nada é apagado da pasta do scanner.")


class ServidorFalso(BaseHTTPRequestHandler):
    """Confere multipart e assinatura como o servidor real; responde 201, 422 ou 503."""

    modo = "ok"

    def do_POST(self):  # noqa: N802
        corpo = self.rfile.read(int(self.headers["Content-Length"]))
        msg = BytesParser(policy=default).parsebytes(b"Content-Type: " + self.headers["Content-Type"].encode() + b"\r\n\r\n" + corpo)
        campos, conteudo = {}, b""
        for parte in msg.iter_parts():
            nome = parte.get_param("name", header="content-disposition")
            if nome == "conteudo":
                conteudo = parte.get_payload(decode=True)
            else:
                campos[nome] = parte.get_content().strip()
        assinatura = campos.pop("assinatura")
        if ServidorFalso.modo == "indisponivel":
            return self._json(503, {"message": "manutenção"})
        if assinatura != assinar(campos, CHAVE) or hashlib.sha256(conteudo).hexdigest() != campos["sha256"]:
            return self._json(422, {"message": "Assinatura do envio inválida."})
        self._json(201, {"sha256": campos["sha256"], "novo": True})

    def _json(self, codigo, dados):
        corpo = json.dumps(dados).encode()
        self.send_response(codigo)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(corpo)))
        self.end_headers()
        self.wfile.write(corpo)

    def log_message(self, *args):  # silencioso
        pass


class EnvioHttpTest(Base):
    def setUp(self):
        super().setUp()
        self.servidor = ThreadingHTTPServer(("127.0.0.1", 0), ServidorFalso)
        threading.Thread(target=self.servidor.serve_forever, daemon=True).start()
        self.url = f"http://127.0.0.1:{self.servidor.server_address[1]}"
        self.arquivo("caixa-9.pdf", b"%PDF-1.4 caixa nove")
        self.captura = varrer(self.pasta, self.diario, lote="LT-2026-0009")[0]

    def tearDown(self):
        self.servidor.shutdown()
        self.servidor.server_close()
        super().tearDown()

    def test_envio_multipart_assinado_e_aceito(self):
        ServidorFalso.modo = "ok"
        self.assertEqual(EnviadorHttp(self.url, "EST-TESTE-01", CHAVE).enviar(self.captura)["sha256"], self.captura.sha256)

    def test_chave_errada_e_recusa_e_servidor_fora_e_sem_rede(self):
        ServidorFalso.modo = "ok"
        with self.assertRaises(Recusado):
            EnviadorHttp(self.url, "EST-TESTE-01", "outra-chave").enviar(self.captura)
        ServidorFalso.modo = "indisponivel"
        with self.assertRaises(SemRede):
            EnviadorHttp(self.url, "EST-TESTE-01", CHAVE).enviar(self.captura)
        with self.assertRaises(SemRede):
            EnviadorHttp("http://127.0.0.1:9", "EST-TESTE-01", CHAVE, timeout=2).enviar(self.captura)

    def test_http_sem_tls_so_em_teste_local(self):
        for url in ("http://acervium.exemplo.gov.br", "http://localhost.exemplo.com", "http://127.0.0.1.exemplo.com", "ftp://127.0.0.1"):
            with self.subTest(url=url), self.assertRaises(ValueError):
                EnviadorHttp(url, "EST", CHAVE)


if __name__ == "__main__":
    unittest.main()
