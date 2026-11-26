"""Estação de escaneamento do Acervium que funciona sem internet (especificação, seção 13, item 12).

O scanner grava na pasta monitorada; a estação registra cada arquivo num diário local (SQLite), com SHA-256,
e envia ao servidor quando a rede volta. Nada é apagado da pasta: o arquivo só é marcado como enviado depois
que o servidor confirma ter recebido o mesmo SHA-256. Só biblioteca padrão do Python.
"""

__version__ = "1.0.0"
