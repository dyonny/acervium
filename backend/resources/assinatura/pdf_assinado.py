#!/usr/bin/env python3
"""Versão assinada de um volume: o PDF original com uma folha de assinaturas no fim.

Chamado pelo Acervium (App\\Servicos\\Assinatura\\GeradorPdfAssinadoPython) com um JSON na entrada padrão:
{
  "entrada": "/caminho/do/volume.pdf",        o PDF do volume (não é alterado)
  "saida": "/caminho/da/versao-assinada.pdf",  arquivo novo
  "documento": "DOC-0001-2026 · volume 1",
  "titulo": "Comunicado ...",
  "orgao": "Instituto ...",
  "hash_base": "<sha256 do PDF do volume>",
  "url_verificacao": "https://.../verificar/assinatura/<codigo>",
  "assinaturas": [{"nome": "...", "papel": "...", "quando": "22/12/2026 18:00", "codigo": "...", "imagem": "/caminho.png"}]
}
Escreve na saída padrão um JSON com o número de páginas do PDF gerado. Usa pikepdf, reportlab e Pillow.
"""
import io
import json
import os
import sys

import pikepdf
from PIL import Image
from reportlab.graphics import renderPDF
from reportlab.graphics.barcode import qr
from reportlab.graphics.shapes import Drawing
from reportlab.lib.pagesizes import A4
from reportlab.lib.utils import ImageReader
from reportlab.pdfbase import pdfmetrics
from reportlab.pdfbase.ttfonts import TTFont
from reportlab.pdfgen import canvas

FONTES = [
    ('/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf', '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf'),
    ('C:/Windows/Fonts/arial.ttf', 'C:/Windows/Fonts/arialbd.ttf'),
]


def fontes():
    """Fonte TrueType embutida (acentos e PDF/A); Helvetica só se nenhuma existir."""
    for normal, negrito in FONTES:
        if os.path.isfile(normal) and os.path.isfile(negrito):
            pdfmetrics.registerFont(TTFont('Assin', normal))
            pdfmetrics.registerFont(TTFont('Assin-B', negrito))
            return 'Assin', 'Assin-B'
    return 'Helvetica', 'Helvetica-Bold'


def imagem_sem_transparencia(caminho):
    """O desenho vem do navegador com fundo transparente: assenta sobre branco."""
    img = Image.open(caminho)
    img.load()
    if img.mode in ('RGBA', 'LA', 'P'):
        img = img.convert('RGBA')
        fundo = Image.new('RGB', img.size, (255, 255, 255))
        fundo.paste(img, mask=img.split()[-1])
        img = fundo
    else:
        img = img.convert('RGB')
    caixa = img.convert('L').point(lambda p: 255 if p < 250 else 0).getbbox()
    if caixa:
        margem = 8
        img = img.crop((max(0, caixa[0] - margem), max(0, caixa[1] - margem),
                        min(img.width, caixa[2] + margem), min(img.height, caixa[3] + margem)))
    return img


def quebrar(c, texto, fonte, tamanho, largura):
    palavras, linhas, atual = str(texto).split(), [], ''
    for p in palavras:
        teste = (atual + ' ' + p).strip()
        if c.stringWidth(teste, fonte, tamanho) <= largura:
            atual = teste
        else:
            if atual:
                linhas.append(atual)
            atual = p
    if atual:
        linhas.append(atual)
    return linhas or ['']


def folha(dados):
    normal, negrito = fontes()
    buf = io.BytesIO()
    larg, alt = A4
    c = canvas.Canvas(buf, pagesize=A4)
    c.setTitle('Folha de assinaturas')
    m = 56
    y = alt - m

    c.setFont(negrito, 16)
    c.drawString(m, y, 'Folha de assinaturas')
    y -= 22
    c.setFont(normal, 10)
    for linha in quebrar(c, dados.get('orgao', ''), normal, 10, larg - 2 * m):
        c.drawString(m, y, linha)
        y -= 13
    y -= 6
    c.setFont(negrito, 10)
    c.drawString(m, y, 'Documento')
    c.setFont(normal, 10)
    c.drawString(m + 80, y, dados.get('documento', ''))
    y -= 14
    for i, linha in enumerate(quebrar(c, dados.get('titulo', ''), normal, 10, larg - 2 * m - 80)[:3]):
        if i == 0:
            c.setFont(negrito, 10)
            c.drawString(m, y, 'Assunto')
            c.setFont(normal, 10)
        c.drawString(m + 80, y, linha)
        y -= 13
    c.setFont(negrito, 10)
    c.drawString(m, y, 'Hash SHA-256 do documento assinado (as páginas anteriores a esta folha)')
    y -= 12
    c.setFont(normal, 8)
    c.drawString(m, y, dados.get('hash_base', ''))
    y -= 20
    c.setLineWidth(0.6)
    c.line(m, y, larg - m, y)
    y -= 14

    caixa_alt = 118
    for a in dados.get('assinaturas', []):
        if y - caixa_alt < 150:
            c.showPage()
            y = alt - m
        topo = y
        img = imagem_sem_transparencia(a['imagem'])
        iw, ih = img.size
        escala = min(220 / iw, 70 / ih, 1.0)
        c.drawImage(ImageReader(img), m, topo - 8 - ih * escala, width=iw * escala, height=ih * escala)
        c.setLineWidth(0.5)
        c.line(m, topo - 84, m + 230, topo - 84)
        c.setFont(negrito, 10)
        c.drawString(m, topo - 97, a.get('nome', ''))
        c.setFont(normal, 9)
        c.drawString(m, topo - 109, a.get('papel', ''))
        x = m + 260
        c.setFont(normal, 9)
        c.drawString(x, topo - 20, 'Assinado eletronicamente em ' + a.get('quando', ''))
        c.drawString(x, topo - 33, 'Código de verificação:')
        c.setFont(normal, 7.5)
        c.drawString(x, topo - 44, a.get('codigo', ''))
        y = topo - caixa_alt - 10

    # Rodapé: QR para a página pública de verificação e a base legal.
    url = dados.get('url_verificacao', '')
    if url:
        codigo_qr = qr.QrCodeWidget(url)
        b = codigo_qr.getBounds()
        lado = 92
        d = Drawing(lado, lado, transform=[lado / (b[2] - b[0]), 0, 0, lado / (b[3] - b[1]), 0, 0])
        d.add(codigo_qr)
        renderPDF.draw(d, c, m, 40)
        c.setFont(negrito, 9)
        c.drawString(m + lado + 12, 112, 'Confira a autenticidade')
        c.setFont(normal, 8)
        for i, linha in enumerate(quebrar(c, url, normal, 8, larg - 2 * m - lado - 12)[:2]):
            c.drawString(m + lado + 12, 99 - i * 11, linha)
        texto = ('Documento assinado eletronicamente no Acervium (Lei 14.063/2020). A assinatura confirma o '
                 'documento de hash indicado acima; qualquer alteração nas páginas anteriores muda esse hash.')
        for i, linha in enumerate(quebrar(c, texto, normal, 7.5, larg - 2 * m - lado - 12)[:4]):
            c.drawString(m + lado + 12, 74 - i * 10, linha)
    c.save()
    return buf.getvalue()


def main():
    dados = json.load(sys.stdin)
    pagina = folha(dados)
    with pikepdf.open(dados['entrada']) as pdf, pikepdf.open(io.BytesIO(pagina)) as assin:
        pdf.pages.extend(assin.pages)
        pdf.save(dados['saida'])
        total = len(pdf.pages)
    json.dump({'paginas': total}, sys.stdout)


if __name__ == '__main__':
    main()
