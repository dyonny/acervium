# Acervium

Sistema de Digitalização e Arquivo Público Municipal. SaaS da WeZ Agência Digital (Maranhão) para prefeituras.

- **Especificação vigente:** [`docs/ESPECIFICACAO.md`](docs/ESPECIFICACAO.md). Substitui decisões anteriores que conflitem com ela.
- **Lacunas entre o repositório e a especificação:** [`docs/analise-lacunas.md`](docs/analise-lacunas.md).

## Decisões fechadas (não reabrir)

- **D1. Organização do acervo configurável por cliente.**
  - Três modelos implementados: por pastas, por metadados e híbrido. O **híbrido** é o padrão e vem pré-selecionado.
  - Enum `organization_model` = `folders | metadata | hybrid`, padrão `hybrid`.
  - Trocar de modelo **não move arquivo**: por baixo, tudo são metadados; as pastas são só uma visão.
- **D2. OCR adotado.**
  - OCRmyPDF + Tesseract em português, no servidor próprio, em CPU, com custo zero por página. É o motor padrão e obrigatório.
  - Qualquer IA externa (classificação, manuscrito) é **módulo opcional, desligado por padrão** e ligado por cliente.
  - Sigilosos e documentos de saúde nunca saem do servidor, mesmo com IA ligada.
- **D3. Unidade de arquivamento.**
  - É o documento ou o processo inteiro, nunca a página solta.
  - Hierarquia: **Órgão → Secretaria (fundo) → Série (classe) → Processo/Dossiê → Volume → Peça → Página**.
  - **Caixa e Lote são unidades de trabalho, não do acervo.** A caixa é a origem física do papel; não é destino no acervo.
- **D4. Volume imutável.**
  - Cada volume vira um PDF/A assinado e imutável; os 13 metadados do Decreto ficam no volume.
  - Juntada entra como peça e arquivo novos. O PDF certificado nunca é reescrito.
- **D5. Backend.**
  - PHP/Laravel + MariaDB.
  - Workers Python para OCR.
  - Fila em Redis com Horizon.
  - Armazenamento S3 compatível em região brasileira, com WORM (object lock) pelo prazo da tabela de temporalidade.
  - Busca em OpenSearch atrás de abstração (Laravel Scout).

## Estado atual

- Protótipo navegável em `prototipo/index.html`: um único arquivo com HTML, CSS e JS. A lista de dados é simulada no navegador.
- Backend Laravel em `backend/`.
  - Ainda segue o modelo antigo (`fundos`, `series`, `caixas`, `documentos`).
  - O modelo da especificação (dossiês, volumes, peças, páginas, classes, lotes) entra na Fase 3, ao lado das tabelas atuais. Nada é apagado sem autorização.
- Demonstração com a "Prefeitura Municipal de Rosário – MA" e faixa fixa "Demonstração – dados fictícios": documentos, pessoas, CPFs e números são inventados. Domínios de exemplo em `rosario.ma.gov.br`.
- Logomarca e favicon em `prototipo/assets/`.

## Base legal

- **Decreto 10.278/2020**:
  - Anexo I: 7 perfis de digitalização (texto P&B, cinza ou colorido a 300 dpi em PDF/A; fotos a 300 dpi RGB em PNG; plantas a 600 dpi em PNG), compressão sem perda.
  - Anexo II: 13 metadados obrigatórios para órgão público.
  - Hash de integridade e assinatura ICP-Brasil.
- **Lei 12.682/2012**: digitalização de documentos.
- **Lei 14.063/2020**: níveis de assinatura (simples, avançada gov.br, qualificada ICP-Brasil).
- **Lei 8.159/1991**: política nacional de arquivos e tabela de temporalidade.
- **Resoluções CONARQ 40/2014 e 44/2020**: eliminação só pela CPAD, com Listagem de Eliminação e Edital de Ciência. O sistema nunca descarta sozinho; permanentes e valor histórico ficam bloqueados.
- **e-ARQ Brasil**: requisitos de SIGAD e RDC-Arq.
- **LAI (Lei 12.527/2011)**: prazo de 20 dias prorrogáveis por mais 10; graus de sigilo reservado, secreto e ultrassecreto.
- **LGPD (Lei 13.709/2018)**: dados pessoais, base legal, minimização, registro de acessos, mascaramento antes de envio externo.
- **Lei 14.133/2021**: licitações, contratos e medição mensal.

## Regras de armazenamento

- O armazenamento principal e a réplica ficam **somente no Brasil**, ambos com **WORM**.
- Google Drive, OneDrive e SFTP servem **apenas para exportar documentos públicos**. Nunca são armazenamento principal, réplica ou destino de documentos sigilosos ou com dados pessoais.

## Regras de trabalho

- Branch de trabalho do modelo vendável: `feature/modelo-vendavel`. Um commit por etapa, com mensagem em português.
- Agentes **um por vez**, nunca em paralelo.
- Não apagar dados, tabelas nem arquivos sem perguntar. As migrações precisam ser reversíveis (`down` funcionando).
- Não renomear pastas, repositório, banco ou domínios sem perguntar.
- Certificados e senhas só no `.env`, nunca no repositório. Nos testes, usar só certificado de teste.
- Testes do protótipo no Playwright (`e2e/`), sem erros no console.

## Convenções

- Responder e documentar sempre em português.
- Nomes de arquivo sem espaço e sem acento (ex.: `revisao-ecc.md`).
