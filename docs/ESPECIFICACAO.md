# Acervium: especificação do produto

Sistema de Digitalização e Arquivo Público Municipal. WeZ | Agência Digital.

- **Versão do briefing:** 25/11/2026. Fonte: `acervium-briefing-orca.txt`.
- **Status:** especificação vigente. Ela substitui decisões anteriores que conflitem com ela.
- **Análise do que já existe e do que falta:** [`analise-lacunas.md`](analise-lacunas.md).

A marca é **Acervium** (antes "Acervia"). Textos visíveis, títulos e documentação usam o nome novo. Pastas, repositórios, bancos e domínios não são renomeados sem consulta.

---

## 1. Regras de trabalho

1. **Primeiro analise, depois mude.** O trabalho começa pela Fase 0 (seção 14) e só avança depois de gravado o relatório de lacunas.
2. **Branch e commits.** Trabalhar no branch `feature/modelo-vendavel`, com um commit por etapa e mensagem clara em português.
3. **Agentes um por vez.** Não rodar agentes em paralelo (o plano Pro tem limite de uso). Usar um agente por vez quando precisar de revisão.
4. **Nada é apagado sem perguntar.** Não apagar dados, tabelas nem arquivos sem consulta. As migrações devem ser reversíveis, com `down` funcionando.
5. **Português.** Responder e documentar em português. Nomes de arquivo sem espaço e sem acento.
6. **Documentação das decisões.** Este briefing fica salvo em `docs/ESPECIFICACAO.md`, e o `CLAUDE.md` registra as decisões da seção 2.
7. **Dados de demonstração fictícios.** Pessoas, CPFs, números de contrato e documentos são inventados, com a faixa "Demonstração – dados fictícios". O modelo de demonstração usa a estrutura da Prefeitura Municipal de Rosário (MA).
8. **Prestação de contas.** Ao terminar cada fase, mostrar o que mudou, como testar e o que ficou pendente.

## 2. Decisões fechadas (não reabrir)

### D1. Organização do acervo configurável por cliente

Os três modelos ficam implementados: **por pastas**, **por metadados** e **híbrido**. Na implantação, escolhe-se com cada prefeitura ou órgão o que melhor se enquadra. O **híbrido** é o padrão recomendado e vem pré-selecionado.

Trocar de modelo **não move nenhum arquivo**. Por baixo, o sistema guarda sempre metadados; as pastas são só uma visão.

### D2. OCR adotado

OCR e PDF/A pesquisável com **OCRmyPDF + Tesseract em português**, rodando no servidor próprio, em CPU, com custo zero por página. Este é o motor padrão e obrigatório do produto.

Qualquer IA externa (classificação, leitura de manuscrito) é **módulo opcional**, desligado por padrão e ligado por cliente na configuração.

### D3. Unidade de arquivamento

A unidade é o documento ou o processo inteiro, nunca a página solta.

Hierarquia: **Órgão → Secretaria → Série → Processo/Dossiê → Volume → Peça → Página**.

**Caixa** e **Lote** são unidades de **trabalho**, não do acervo.

### D4. Cada volume vira um PDF/A assinado e imutável

Juntadas posteriores entram como peça e arquivo novos. O PDF certificado nunca é reescrito.

### D5. Backend

| Camada | Escolha |
|---|---|
| Aplicação e banco | PHP/Laravel + MariaDB |
| OCR | Workers em Python |
| Fila | Redis |
| Armazenamento | Objetos compatível com S3 em região brasileira, com bloqueio contra exclusão (WORM / object lock) pelo prazo da tabela de temporalidade |
| Busca | OpenSearch, atrás de uma camada de abstração (por exemplo, Laravel Scout) para poder trocar |

## 3. Configuração por cliente

Tela **Configurações → Organização do acervo**.

### 3.1 Modelo de organização

Rádio, com uma descrição curta de cada opção:

| Modelo | Como funciona | Para quem | Limite |
|---|---|---|---|
| **Por pastas** | Árvore fixa Secretaria › Série › Ano › Processo | Prefeituras pequenas e servidores acostumados a pastas | O documento aparece num lugar só |
| **Por metadados** | Filtros e buscas (tipo, secretaria, ano, fornecedor, servidor) | Procuradoria, controle interno, auditoria | — |
| **Híbrido (padrão)** | Pastas virtuais geradas dos metadados + filtros + dossiês | Recomendado | — |

No híbrido, o mesmo documento aparece em várias visões, sem cópia.

### 3.2 a 3.9 Demais configurações

- **3.2 Ordem das pastas virtuais.** Níveis arrastáveis. Exemplos: Secretaria › Série › Ano, ou Série › Ano › Secretaria.
- **3.3 Estrutura do órgão.** Secretarias, fundos e autarquias. A Câmara entra como órgão próprio, se contratada.
- **3.4 Plano de classificação e tabela de temporalidade.** Carregados com o modelo do CONARQ para atividades-meio. A Comissão Permanente de Avaliação (CPAD) do município ajusta as atividades-fim.
- **3.5 Tipos documentais e campos obrigatórios por tipo.** Exemplos: contrato → fornecedor e valor; portaria → servidor e número.
- **3.6 Regras de arquivamento automático.** Exemplo: "se tipo = Contrato → série Contratos, prazo da tabela".
- **3.7 Modo padrão de separação no Novo Lote.** Com separadores, ou organizado pela IA.
- **3.8 Política de IA.** Módulos opcionais, todos **desligados** por padrão:
  - classificação e extração de metadados por API, enviando **só texto**, com CPF, RG, nomes e endereços mascarados;
  - leitura por imagem só das páginas em que o OCR falhou;
  - lista de tipos e sigilos que **nunca** saem do servidor (sigilosos e saúde marcados por padrão).
- **3.9 Limite de confiança.** Abaixo dele, o campo vai para a conferência humana.

**Modelagem sugerida:** tabela `settings` por órgão (JSON validado) ou tabelas próprias; enum `organization_model` = `folders | metadata | hybrid` (padrão `hybrid`).

## 4. Modelo de dados (migrações Laravel)

### Acervo (permanente)

| Tabela | Campos |
|---|---|
| `orgaos` | nome, tipo (prefeitura, câmara, autarquia), cnpj, municipio |
| `secretarias` (fundos) | orgao_id, nome, sigla, ativa |
| `classes` (plano de classificação) | codigo, nome, pai_id, prazo corrente, prazo intermediário, destinação (eliminação, guarda permanente), valor_historico (bool) |
| `tipos_documentais` | nome, classe_id padrão, campos obrigatórios (json), perfil de digitalização padrão |
| `dossies` (processo ou documento avulso) | orgao_id, secretaria_id, classe_id, natureza (processo, documento_avulso), numero, ano, interessado, assunto, sigilo (publico, restrito, sigiloso), contem_dado_pessoal, contem_dado_saude, legal_hold (bool) |
| `volumes` (**nível certificado**, 1 PDF/A cada) | dossie_id, numero_volume, folha_inicial, folha_final, folhas_declaradas, folhas_lidas, lote_id, caminho_objeto, hash_sha256, assinatura_info, carimbo_tempo, status (capturado, em_conferencia, certificado, bloqueado) e os **13 metadados do Decreto** (seção 9.2) |
| `pecas` | volume_id, tipo_documental_id, titulo, data_documento, pagina_inicial, pagina_final, campos (json), origem (separador, ia_confirmada, manual) |
| `paginas` | volume_id, ordem_no_pdf, numero_folha, lado (frente, verso), verso_em_branco (bool; registra sem imagem), texto_ocr, confianca_ocr, perfil_imagem (300 dpi mono, cinza, RGB, 600 dpi PNG) |
| `juntadas` | dossie_id, volume_novo_id, motivo, data (nunca altera o volume antigo) |

### Trabalho (operacional)

| Tabela | Campos |
|---|---|
| `caixas` | orgao_id, secretaria_id, codigo_qr, endereco_fisico (estante, prateleira), situacao (no_arquivo, em_digitalizacao, devolvida, aguardando_avaliacao), movimentações |
| `lotes` | caixa_id, operador_id, estacao, modo_separacao (separadores ou ia; **escolhido na abertura, imutável depois**), campos herdados (secretaria, classe, faixa de anos), status, páginas, datas |
| `emprestimos_originais` | quem retirou o papel, quando, devolução |

### Regras

- Um volume **nunca** fica dividido entre dois lotes.
- Documento avulso = dossiê de natureza `documento_avulso` com um único volume.
- Tudo grava trilha de auditoria (seção 10).

## 5. Os três modos de entrada (botão "Capturar")

### 5.1 Novo Lote: digitalização em massa de caixas

Informa caixa, secretaria, série, faixa de anos, operador e o **modo de separação**, escolhido aqui e válido para o lote inteiro:

- **a) Com separadores** (recomendado para processos). Capas e separadores QR são inseridos na preparação, e o sistema corta nos QR.
- **b) Organizado pela IA** (papel solto e misturado, até fora de ordem). A IA agrupa as páginas em documentos, reordena pela numeração, cabeçalho e data, e sugere tipo e metadados.
  - **Nada é arquivado sem conferência humana:** o lote inteiro passa pela fila, com a sugestão ao lado das páginas.
  - Este modo depende do módulo de IA estar ligado para o cliente. Se estiver desligado, a opção aparece desabilitada, com a explicação.
  - Na medição, o modo IA pode ter preço próprio por página.

### 5.2 Novo Processo: um processo físico com volumes

Informa número, ano, interessado, assunto, quantidade de volumes e de folhas. Gera as capas de processo com QR. A IA, se ligada, sugere as peças; sem IA, o conferente marca as peças.

### 5.3 Novo Documento: documento avulso do dia a dia

O usuário envia o arquivo. O sistema sugere tipo e destino pelas regras (e pela IA, se ligada), e o usuário confirma.

Os três modos terminam do mesmo jeito: PDF/A assinado, metadados completos e documento visível nas pastas virtuais e na busca.

## 6. Capas e separadores com QR

Gerador próprio, em PDF para imprimir. O Acervium imprime essas folhas e as **remove** da imagem final.

| Folha | Conteúdo |
|---|---|
| Etiqueta de caixa | Id da caixa e endereço físico |
| Capa de lote | Lote, secretaria, série, anos e modo |
| Capa de processo | Número do processo, volume e **folhas declaradas**. Fecha o volume anterior, abre um PDF novo e confere a contagem. |
| Separador de peça (opcional) | Tipo da peça, se conhecido |
| Separador de documento | Entre documentos avulsos |
| Marcador de folha fora do padrão | Posição e número da folha onde a planta ou foto retirada deve voltar |

**Conteúdo do QR:** JSON curto assinado (HMAC) com tipo e ids, para evitar QR forjado. Leitura com zbar/pyzbar no worker.

## 7. Fluxo de captura (pipeline)

1. **Recebimento da caixa:** etiqueta QR, endereço e registro de saída do arquivo da prefeitura.
2. **Abertura do lote:** herda campos e escolhe o modo de separação.
3. **Preparação:** grampos, dobras, folhas fora do padrão e capas QR.
4. **Escaneamento** contínuo para a pasta monitorada da estação.
5. **Controle automático de imagem:** resolução mínima, inclinação forte, página cortada, página dupla. Reprova e pede reescaneamento.
6. **Separação** pelos QR (ou agrupamento pela IA) e conferência **folhas declaradas × lidas**. Diferença bloqueia a certificação até alguém justificar.
7. **OCR** (seção 8): PDF/A pesquisável e texto por página.
8. **Classificação** pelas regras do cliente; IA só se o módulo estiver ligado. Campo abaixo do limite de confiança vai para a fila de conferência.
9. **Conferência pelo teclado:** Enter confirma, Tab corrige o campo.
10. **Certificação** por volume: hash SHA-256, assinatura ICP-Brasil (PAdES) e carimbo do tempo.
11. **Arquivamento:** grava no armazenamento com bloqueio pelo prazo da classe, indexa na busca, e a caixa volta ao arquivo com registro.

**Fila:** Redis + Laravel Horizon para orquestração. Workers em Python consomem os jobs (ocr, separacao, certificacao). A estação de escaneamento deve tolerar queda de internet e reenviar depois.

## 8. OCR adotado: OCRmyPDF + Tesseract (CPU, custo zero)

**Instalar no servidor de processamento:**

- ocrmypdf, tesseract-ocr, tesseract-ocr-por (preferir o modelo `tessdata_best` para português), ghostscript;
- unpaper (opcional);
- jbig2enc **só** em modo sem perda;
- **não** instalar pngquant (evitar compressão com perda).

**Comando base por volume** (ajustar após testes):

```sh
ocrmypdf -l por --output-type pdfa-2 --rotate-pages \
         --optimize 1 --sidecar volume.txt \
         entrada.pdf volume_pdfa.pdf
```

**Regras:**

- `--optimize 1` faz só otimizações sem perda, como exige o Decreto. **Não** usar `--optimize 2/3`, `--jbig2-lossy` nem conversões JPEG com perda.
- **Não** usar `--deskew` nem `--clean-final` no arquivo certificado sem aprovação: eles alteram a imagem do original. `--rotate-pages` só gira a página inteira.
- **Texto por página:** extrair página a página (hOCR, `--sidecar` separado por página, ou `pdftotext -f N -l N`) e gravar em `paginas.texto_ocr` com a confiança. A busca precisa apontar a folha.
- **Perfis do Anexo I** (seção 9.1): o perfil é definido pelo tipo documental e registrado na página. Plantas e mapas vão a 600 dpi em PNG, inseridos na posição correta do volume.
- **Paralelismo:** um processo de OCR por núcleo de CPU, parametrizável.
- **Rastreabilidade:** registrar em cada volume a versão do OCRmyPDF e do Tesseract, o idioma e a data. A auditoria precisa saber como o texto foi gerado.
- **Módulos opcionais** (desligados por padrão; ver 3.8): PaddleOCR-VL local em GPU para páginas difíceis; classificação por API só com texto mascarado; leitura por imagem só das páginas com baixa confiança. Implementar como **provedores intercambiáveis** atrás de uma interface, para trocar sem mexer no pipeline.

## 9. Requisitos legais (implementados como regra de sistema)

### 9.1 Decreto 10.278/2020, Anexo I: padrões mínimos

| Documento | Resolução | Cor | Formato |
|---|---|---|---|
| Texto impresso P&B sem ilustração | 300 dpi | Monocromático | PDF/A |
| Texto impresso P&B com ilustração | 300 dpi | Escala de cinza | PDF/A |
| Texto impresso colorido | 300 dpi | RGB | PDF/A |
| Manuscrito P&B | 300 dpi | Escala de cinza | PDF/A |
| Manuscrito colorido | 300 dpi | RGB | PDF/A |
| Fotografias e cartazes | 300 dpi | RGB | PNG |
| Plantas e mapas | 600 dpi | Monocromático | PNG |

Compressão, se houver, sem perda.

### 9.2 Decreto 10.278/2020, Anexo II: metadados mínimos

Os 13 campos são **obrigatórios**, porque o cliente é órgão público. O volume não certifica com campo vazio.

| Para todos | Para órgãos públicos |
|---|---|
| Assunto | Classe |
| Autor (nome) | Data de produção do original |
| Data e local da digitalização | Destinação prevista (eliminação ou guarda permanente) |
| Identificador do documento digital | Gênero |
| Responsável pela digitalização | Prazo de guarda |
| Título | |
| Tipo documental | |
| Hash (checksum) da imagem | |

### 9.3 a 9.11 Demais normas

- **9.3 Art. 5:** a equivalência ao original exige assinatura ICP-Brasil, Anexo I e Anexo II.
- **9.4 Art. 9:** o físico só pode ser descartado após digitalização conforme o Decreto, e **nunca** se tiver valor histórico.
- **9.5 Art. 10:** armazenamento protegido contra alteração e destruição, com indexação de metadados que permita localizar e conferir.
- **9.6 Resoluções CONARQ 40/2014 e 44/2020:** eliminação só pela CPAD, com Listagem de Eliminação e Edital de Ciência publicado. O sistema **prepara** os documentos; nunca descarta sozinho.
- **9.7** Lei 8.159/1991 (arquivos públicos), Lei 12.682/2012 (digitalização) e e-ARQ Brasil (requisitos de sistema de gestão arquivística).
- **9.8 LAI (Lei 12.527/2011):** prazo de 20 + 10 dias, graus de sigilo, tarja de dados pessoais antes de publicar.
- **9.9 LGPD (Lei 13.709/2018):** minimização, controle de acesso, registro de operações, contrato de operador, mascaramento antes de envio externo.
- **9.10 Lei 14.063/2020:** níveis de assinatura (simples, avançada gov.br, qualificada ICP-Brasil).
- **9.11 Lei 14.133/2021:** medição mensal e fiscalização do contrato.

## 10. Cuidados que fazem diferença legal (regras de negócio)

1. A numeração de folhas é igual à do papel. O verso em branco é registrado, sem pular numeração.
2. O PDF assinado nunca é alterado. Juntada = peça e arquivo novos. Correção de metadado = nova versão do registro, com a anterior preservada e o motivo.
3. Os metadados do Decreto ficam no nível do **volume**; os campos de peça são índice.
4. Folhas fora do padrão são inseridas na posição original.
5. Contagem de folhas declaradas × lidas bloqueia a certificação se divergir.
6. Descarte nunca é automático. Permanentes e documentos de valor histórico ficam bloqueados.
7. Bloqueio contra exclusão pelo prazo de cada classe da tabela de temporalidade (permanentes: indeterminado).
8. Trilha de auditoria de tudo: ver, baixar, alterar metadado, exportar, pedir descarte, mudar configuração (quem, quando, IP).
9. Permissão aplicada **no servidor** antes de qualquer busca. Quem não tem acesso recebe o mesmo "não encontrado" de um documento inexistente.

## 11. Busca

- O resultado é uma **folha**: "Processo 0123/2014, volume 1, fl. 37", abrindo o PDF naquela página com o termo destacado.
- Texto completo por página em português, tolerante a acentos e erros comuns de OCR, mais filtros por metadados.
- Filtro de permissão e sigilo antes da consulta.
- Dossiês por relação: fornecedor, servidor, imóvel.
- Busca em linguagem natural só com o módulo de IA ligado, mostrando os filtros aplicados.

## 12. Cuidados comerciais que viram funcionalidade

- **Exportação completa em formato aberto** (PDF/A + metadados JSON/XML, pacote BagIt), disponível para a gestão a qualquer momento.
- **Boletim de medição mensal** gerado pelo sistema: páginas certificadas por lote, secretaria e modo de separação.
- **Sigilosos e saúde nunca saem do servidor nacional**, mesmo com a IA ligada.
- **Contrato de operador de dados (LGPD) e devolução do acervo** ao fim do contrato, com o relatório que comprova a devolução.

## 13. Melhorias adicionais (backlog priorizado)

| Prioridade | Nº | Item |
|---|---|---|
| Alta (atacam o maior custo, a mão de obra) | 1 | Contagem de folhas declarada × lida (bloqueio de certificação) |
| | 2 | Controle automático de imagem antes da conferência |
| | 3 | Conferência por amostragem estatística em lotes de alta confiança |
| | 4 | Painel de produtividade por operador e estação |
| Média | 5 | Detecção de duplicatas (imagem e texto) |
| | 6 | Endereçamento físico das caixas e "onde está o original" |
| | 7 | Empréstimo do original com cadeia de custódia |
| | 8 | Congelamento por processo (legal hold) |
| | 9 | Dossiês por relação |
| | 10 | Portal LAI com tarja automática |
| | 11 | Alertas de prazo de guarda e de pedidos LAI |
| | 12 | Estação de escaneamento que funciona sem internet |
| Depois | 13 | Aplicativo de celular que lê o QR da caixa |
| | 14 | Assistente de IA que executa tarefas só com aprovação de servidor |

## 14. Ordem de execução

### Fase 0: análise (não altera código)

- Inventariar o repositório: protótipo (`prototipo/index.html`), backend Laravel (`backend/`), docs existentes (`docs/revisao-ecc.md` etc.) e `CLAUDE.md`.
- Gravar `docs/analise-lacunas.md` com uma tabela por item deste briefing (existe, parcial, não existe, conflita), com o caminho do arquivo.
- Listar os conflitos com decisões antigas (nome Acervia, IA obrigatória, estrutura sem volume e peça) e como resolver cada um.
- Commit. Mostrar o resumo e seguir para a Fase 1.

### Fase 1: documentação e decisões

- `docs/ESPECIFICACAO.md` (este briefing em Markdown) e `CLAUDE.md` atualizado com D1 a D5. Commit.

### Fase 2: protótipo (`prototipo/index.html`), mantendo o visual atual

- Configurações → Organização do acervo (3 modelos, híbrido padrão), com a navegação mudando conforme o modelo escolhido.
- Botão Capturar com os 3 modos. Novo Lote com a escolha do modo de separação na abertura (modo IA desabilitado se o módulo estiver desligado).
- Tela do Processo: volumes, peças como índice lateral e visualizador que abre na folha.
- Busca que devolve a folha.
- Gerador de capas e separadores QR (pré-visualização imprimível).
- Fila de conferência com a contagem declarada × lida.
- Configurações → OCR, mostrando o motor adotado (OCRmyPDF + Tesseract, CPU) e os módulos opcionais desligados.
- Testar no Playwright (não no Chrome do usuário), sem erros no console. Um commit por tela.

### Fase 3: backend Laravel

- Migrações e models da seção 4; seeders com o modelo de Rosário (dados fictícios) e o plano de classificação base.
- Configuração por órgão (seção 3), com `organization_model` padrão `hybrid`.
- Fila e worker Python de OCR (seção 8), com testes que usam PDFs de exemplo gerados no próprio teste.
- Certificação: hash e assinatura PAdES com certificado de **teste**. Nunca commitar certificado real nem senha; usar `.env` e documentar.
- Trilha de auditoria e políticas de permissão no servidor.
- Testes automatizados (Pest/PHPUnit) para:
  - modelo de organização;
  - bloqueio por contagem de folhas;
  - imutabilidade do volume certificado;
  - permissão antes da busca;
  - bloqueio de descarte de permanentes.
- Um commit por módulo.

### Fase 4: revisão

- Uma revisão por vez, com os agentes do ECC: security-reviewer, depois architect, depois a11y-architect.
- Gravar os achados em `docs/revisao-modelo-vendavel.md` e corrigir os críticos.

## 15. Fora do escopo desta rodada

- **Deploy em produção.** O servidor do Acervium será separado da VPS dos sites WordPress; não usar a VPS compartilhada para documentos reais.
- **Certificado e carimbo reais.** Integração com certificado ICP-Brasil real e carimbo do tempo real fica fora: deixar a interface pronta e usar mocks ou teste.
- **IA externa ligada por padrão.**

*As seções legais resumem normas para orientar o produto e não substituem parecer jurídico.*
