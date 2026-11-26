"""Worker de OCR do Acervium.

OCRmyPDF + Tesseract em português, em CPU, no servidor próprio (decisão D2; especificação, seção 8).
Consome pedidos de OCR do Laravel por uma lista no Redis e devolve o texto de cada página.
"""

__version__ = "1.0.0"
