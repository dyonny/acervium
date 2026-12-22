#!/usr/bin/env python3
"""Versão assinada de um volume: o PDF original com um carimbo de assinatura no rodapé de cada página e uma
folha de assinaturas no fim. O arquivo do volume (o certificado) não é alterado: tudo vai para um arquivo novo.

Chamado pelo Acervium (App\\Servicos\\Assinatura\\GeradorPdfAssinadoPython) com um JSON na entrada padrão:
{
  "entrada": "/caminho/do/volume.pdf",        o PDF do volume (não é alterado)
  "saida": "/caminho/da/versao-assinada.pdf",  arquivo novo
  "documento": "DOC-0001-2026 · volume 1",
  "titulo": "Comunicado ...",
  "orgao": "Instituto ...",
  "hash_base": "<sha256 do PDF do volume>",
  "url_verificacao": "https://.../verificar/assinatura/<codigo>",
  "plataforma": "PLATAFORMA ACERVIUM, OPERADA POR ... , CNPJ ...",
  "assinaturas": [{"nome": "...", "papel": "...", "quando": "22/12/2026 18:00", "codigo": "...", "imagem": "/caminho.png"}]
}
Escreve na saída padrão um JSON com o total de páginas do PDF gerado e quantas são da folha de assinaturas. Usa pikepdf, reportlab e Pillow.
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
    c.drawString(m, y, 'Hash SHA-256 do PDF certificado (o original, sem esta folha e sem os carimbos de rodapé)')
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
        texto = ('Documento assinado eletronicamente no Acervium (Lei 14.063/2020). A assinatura confirma o PDF '
                 'certificado de hash indicado acima; o original continua guardado sem alteração no Acervium.')
        for i, linha in enumerate(quebrar(c, texto, normal, 7.5, larg - 2 * m - lado - 12)[:4]):
            c.drawString(m + lado + 12, 74 - i * 10, linha)
    # Quem opera a plataforma (a marca Acervium não é pessoa jurídica): linha centralizada no pé da folha.
    plataforma = dados.get('plataforma', '')
    if plataforma:
        c.setLineWidth(0.4)
        c.line(m, 32, larg - m, 32)
        tamanho = 7.5
        while tamanho > 6 and c.stringWidth(plataforma, negrito, tamanho) > larg - 2 * m:
            tamanho -= 0.25
        c.setFont(negrito, tamanho)
        for i, linha in enumerate(quebrar(c, plataforma, negrito, tamanho, larg - 2 * m)[:2]):
            c.drawCentredString(larg / 2, 22 - i * 9, linha)
    c.save()
    return buf.getvalue()


def herdado(pagina, chave):
    """Atributo da página que pode vir do nó pai (/Rotate, /MediaBox, /CropBox)."""
    no = pagina.obj
    while no is not None:
        if chave in no:
            return no[chave]
        no = no.get('/Parent')
    return None


def texto_carimbo(dados):
    nomes = [a.get('nome', '') for a in dados.get('assinaturas', [])]
    if len(nomes) == 1:
        quem = nomes[0] + ' (' + dados['assinaturas'][0].get('papel', '') + ') em ' + dados['assinaturas'][0].get('quando', '')
    elif len(nomes) <= 3:
        quem = ', '.join(nomes[:-1]) + ' e ' + nomes[-1]
    else:
        quem = ', '.join(nomes[:2]) + ' e mais ' + str(len(nomes) - 2) + ' pessoas'
    return 'Assinado eletronicamente por ' + quem, 'Confira a autenticidade em ' + dados.get('url_verificacao', '')


def carimbo(dados, largura, altura, giro):
    """Rodapé de uma página, no espaço da página sem giro; o desenho é girado para ficar no pé de quem lê."""
    normal, negrito = fontes()
    buf = io.BytesIO()
    c = canvas.Canvas(buf, pagesize=(largura, altura))
    giro = int(giro or 0) % 360
    if giro == 90:
        c.translate(largura, 0)
        c.rotate(90)
        w = altura
    elif giro == 180:
        c.translate(largura, altura)
        c.rotate(180)
        w = largura
    elif giro == 270:
        c.translate(0, altura)
        c.rotate(270)
        w = altura
    else:
        w = largura
    linha1, linha2 = texto_carimbo(dados)
    tamanho = 7
    util = w - 24
    while tamanho > 4.5 and max(c.stringWidth(linha1, negrito, tamanho), c.stringWidth(linha2, normal, tamanho)) > util:
        tamanho -= 0.25
    faixa = tamanho * 2 + 8
    c.saveState()
    c.setFillColorRGB(1, 1, 1)
    c.setFillAlpha(0.8)
    c.rect(0, 0, w, faixa, stroke=0, fill=1)
    c.restoreState()
    c.setFillColorRGB(0.04, 0.16, 0.29)
    c.setFont(negrito, tamanho)
    c.drawCentredString(w / 2, faixa - tamanho - 3, linha1)
    c.setFont(normal, tamanho)
    c.drawCentredString(w / 2, 4, linha2)
    c.save()
    return buf.getvalue()


def carimbar(pdf, dados):
    """Põe o carimbo no rodapé de cada página do PDF, como um Form XObject desenhado por cima do conteúdo."""
    for n, pagina in enumerate(pdf.pages):
        caixa = herdado(pagina, '/CropBox') or herdado(pagina, '/MediaBox')
        x0, y0, x1, y1 = [float(v) for v in caixa]
        x0, x1 = min(x0, x1), max(x0, x1)
        y0, y1 = min(y0, y1), max(y0, y1)
        with pikepdf.open(io.BytesIO(carimbo(dados, x1 - x0, y1 - y0, herdado(pagina, '/Rotate')))) as sobre:
            forma = pdf.copy_foreign(sobre.pages[0].as_form_xobject())
        nome = pagina.add_resource(forma, pikepdf.Name.XObject, prefix='Assin')
        # q/Q em volta do conteúdo antigo: o carimbo não herda transformações que a página deixou abertas.
        pagina.contents_add(pikepdf.Stream(pdf, b'q\n'), prepend=True)
        pagina.contents_add(pikepdf.Stream(pdf, b'Q\nq 1 0 0 1 %.4f %.4f cm %s Do Q\n' % (x0, y0, str(nome).encode())))


def main():
    dados = json.load(sys.stdin)
    pagina = folha(dados)
    with pikepdf.open(dados['entrada']) as pdf, pikepdf.open(io.BytesIO(pagina)) as assin:
        if dados.get('carimbo', True):
            carimbar(pdf, dados)
        pdf.pages.extend(assin.pages)
        pdf.save(dados['saida'])
        total = len(pdf.pages)
        folhas = len(assin.pages)
    json.dump({'paginas': total, 'paginas_folha': folhas}, sys.stdout)


if __name__ == '__main__':
    main()
