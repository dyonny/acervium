# Worker de OCR do Acervium

O motor padrão e obrigatório do produto é o OCRmyPDF com Tesseract em português, rodando em CPU no servidor próprio, com custo zero por página (decisão D2; especificação, seção 8).

## Como funciona

1. O Laravel publica um pedido por volume na lista `acervium:ocr:pedidos` do Redis.
2. Este worker roda o OCRmyPDF, gera o PDF/A-2 pesquisável e separa o texto por página, usando o `--sidecar`.
3. O worker devolve o texto na lista `acervium:ocr:resultados`.
4. O comando `php artisan acervium:ocr-resultados`, agendado a cada minuto, grava o texto em `paginas.texto_ocr`. Também registra no volume o motor, o idioma e a data.

O formato dos pedidos e dos resultados está descrito em `acervium_ocr/worker.py`.

## Regras garantidas no código

| Regra | Onde |
|---|---|
| `--output-type pdfa-2`, `-l por`, `--rotate-pages` e `--optimize 1` (só otimização sem perda) | `acervium_ocr/comando.py` |
| `--deskew`, `--clean-final`, `--jbig2-lossy` e `--optimize 2/3` são recusados, porque alteram o original ou usam compressão com perda | `acervium_ocr/comando.py` |
| Texto por página, sem perder a posição das páginas sem texto | `acervium_ocr/texto.py` |
| Provedores intercambiáveis; o PaddleOCR-VL vem desligado | `acervium_ocr/provedores.py` |
| QR das capas assinado com HMAC; QR forjado é recusado | `acervium_ocr/qr.py` |
| Medidas de cada página para o controle de imagem (dpi, inclinação, tinta) e dHash para duplicatas. O servidor aplica o Anexo I do Decreto 10.278 (seção 13, itens 2 e 5) | `acervium_ocr/imagem.py` |

## Instalação no servidor de processamento (Debian/Ubuntu)

```sh
sudo apt install ocrmypdf tesseract-ocr tesseract-ocr-por ghostscript unpaper jbig2enc zbar-tools
# Não instalar pngquant: compressão com perda.
# Preferir o modelo tessdata_best de português em /usr/share/tesseract-ocr/*/tessdata/por.traineddata.
python3 -m venv .venv && . .venv/bin/activate
pip install -r requirements.txt
```

O `jbig2enc` deve ser usado só em modo sem perda.

## Variáveis de ambiente

| Variável | Padrão | Uso |
|---|---|---|
| `REDIS_URL` | `redis://127.0.0.1:6379/0` | Redis compartilhado com o Laravel |
| `ACERVIUM_OCR_FILA_PEDIDOS` | `acervium:ocr:pedidos` | Fila de pedidos |
| `ACERVIUM_OCR_FILA_RESULTADOS` | `acervium:ocr:resultados` | Fila de resultados |
| `ACERVIUM_OCR_PARALELO` | número de núcleos | Processos de OCR em paralelo, um por núcleo |
| `ACERVIUM_QR_CHAVE` | nenhum | Mesma chave HMAC do `.env` do Laravel |

## Rodar

```sh
python -m acervium_ocr.worker
```

Em produção, o worker roda como serviço do systemd, com reinício automático.

## Testes

```sh
python -m unittest -v
```

O teste de integração gera um PDF dentro do próprio teste e roda o OCRmyPDF de verdade. Ele é pulado automaticamente quando o OCRmyPDF e o Tesseract não estão instalados.
