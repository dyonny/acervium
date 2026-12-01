"""Diário local da estação (SQLite): o que foi capturado, o que já foi enviado e o que falhou.

É a memória da estação quando não há internet. Uma linha por arquivo; o id_local (UUID) acompanha o arquivo
até o servidor e torna o reenvio idempotente. O mesmo conteúdo (mesmo SHA-256) não é registrado duas vezes.
"""

from __future__ import annotations

import hashlib
import sqlite3
import uuid
from dataclasses import dataclass
from datetime import datetime, timezone
from pathlib import Path

ESQUEMA = """
create table if not exists capturas (
    id_local text primary key,
    caminho text not null,
    arquivo text not null,
    sha256 text not null unique,
    bytes integer not null,
    paginas integer,
    lote text,
    capturado_em text not null,
    situacao text not null default 'pendente',  -- pendente | enviado | recusado
    tentativas integer not null default 0,
    ultimo_erro text,
    enviado_em text
);
"""


@dataclass(frozen=True)
class Captura:
    id_local: str
    caminho: str
    arquivo: str
    sha256: str
    bytes: int
    paginas: int | None
    lote: str | None
    capturado_em: str
    situacao: str
    tentativas: int


def sha256_arquivo(caminho: Path) -> str:
    h = hashlib.sha256()
    with open(caminho, "rb") as f:
        for bloco in iter(lambda: f.read(1024 * 1024), b""):
            h.update(bloco)
    return h.hexdigest()


class Diario:
    def __init__(self, caminho: str | Path):
        self.conexao = sqlite3.connect(str(caminho))
        self.conexao.row_factory = sqlite3.Row
        self.conexao.executescript(ESQUEMA)

    def fechar(self) -> None:
        self.conexao.close()

    def registrar(self, caminho: Path, lote: str | None = None, paginas: int | None = None, agora: datetime | None = None) -> Captura | None:
        """Registra um arquivo novo. Devolve None se o mesmo conteúdo já estava no diário."""
        sha = sha256_arquivo(caminho)
        if self.conexao.execute("select 1 from capturas where sha256 = ?", (sha,)).fetchone():
            return None
        momento = (agora or datetime.now(timezone.utc)).isoformat(timespec="seconds")
        id_local = str(uuid.uuid4())
        with self.conexao:
            self.conexao.execute(
                "insert into capturas (id_local, caminho, arquivo, sha256, bytes, paginas, lote, capturado_em) values (?, ?, ?, ?, ?, ?, ?, ?)",
                (id_local, str(caminho), caminho.name, sha, caminho.stat().st_size, paginas, lote, momento),
            )
        return self.obter(id_local)

    def obter(self, id_local: str) -> Captura | None:
        linha = self.conexao.execute("select * from capturas where id_local = ?", (id_local,)).fetchone()
        return self._captura(linha) if linha else None

    def pendentes(self, limite: int = 50) -> list[Captura]:
        linhas = self.conexao.execute("select * from capturas where situacao = 'pendente' order by capturado_em, id_local limit ?", (limite,)).fetchall()
        return [self._captura(l) for l in linhas]

    def marcar_enviado(self, id_local: str, agora: datetime | None = None) -> None:
        with self.conexao:
            self.conexao.execute(
                "update capturas set situacao = 'enviado', enviado_em = ?, ultimo_erro = null where id_local = ?",
                ((agora or datetime.now(timezone.utc)).isoformat(timespec="seconds"), id_local),
            )

    def marcar_falha(self, id_local: str, erro: str, recusado: bool = False) -> None:
        """Falha de rede: continua pendente. Recusa do servidor (assinatura, conteúdo): fica 'recusado' para alguém olhar."""
        with self.conexao:
            self.conexao.execute(
                "update capturas set tentativas = tentativas + 1, ultimo_erro = ?, situacao = case when ? then 'recusado' else situacao end where id_local = ?",
                (erro[:500], 1 if recusado else 0, id_local),
            )

    def resumo(self) -> dict[str, int]:
        return {l["situacao"]: l["n"] for l in self.conexao.execute("select situacao, count(*) as n from capturas group by situacao")}

    @staticmethod
    def _captura(l: sqlite3.Row) -> Captura:
        return Captura(l["id_local"], l["caminho"], l["arquivo"], l["sha256"], l["bytes"], l["paginas"], l["lote"], l["capturado_em"], l["situacao"], l["tentativas"])
