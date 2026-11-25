# Acervium

Sistema de Digitalização e Arquivo Público Municipal. SaaS da WeZ Agência Digital (Maranhão) para prefeituras.

## Estado atual

- Protótipo navegável em `prototipo/index.html`: um único arquivo com HTML, CSS e JS.
- Demonstração com a "Prefeitura Municipal de Rosário – MA" e faixa fixa "Demonstração – dados fictícios": os 12.480 documentos, pessoas, CPFs e números são inventados.
- Estrutura do acervo: Fundo (secretaria) > Série documental > Caixa > Documento. Domínios de exemplo em `rosario.exemplo.gov.br`.
- Logomarca e favicon em `prototipo/assets/`.

## Base legal

- **Decreto 10.278/2020**: 300 dpi para texto e 600 dpi para plantas, PDF/A, 13 metadados obrigatórios, hash de integridade e assinatura ICP-Brasil.
- **Lei 12.682/2012**: digitalização de documentos.
- **Lei 14.063/2020**: assinaturas eletrônicas no setor público.
- **Lei 8.159/1991**: política nacional de arquivos, tabela de temporalidade.
- **e-ARQ Brasil**: requisitos de SIGAD e RDC-Arq.
- **LAI (Lei 12.527/2011)**: prazo de 20 dias prorrogáveis por mais 10; graus de sigilo reservado, secreto e ultrassecreto.
- **LGPD (Lei 13.709/2018)**: dados pessoais, base legal, minimização, registro de acessos.
- **Lei 14.133/2021**: licitações e contratos.

## Stack planejada (produção)

- PHP/Laravel e MariaDB
- Workers em Python para OCR (OCRmyPDF e Tesseract)
- Busca com Meilisearch ou OpenSearch
- MinIO/S3 com object lock (WORM)
- Certificado A1 guardado em HSM ou KMS

## Regras de armazenamento

- O armazenamento principal e a réplica ficam **somente no Brasil**, ambos com **WORM**.
- Google Drive, OneDrive e SFTP servem **apenas para exportar documentos públicos**. Nunca são armazenamento principal, réplica ou destino de documentos sigilosos ou com dados pessoais.

## Convenções

- Responder sempre em português.
- Nomes de arquivo sem espaço e sem acento (ex.: `revisao-ecc.md`).
