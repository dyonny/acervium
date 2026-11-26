# Revisão do modelo vendável (Fase 4)

Foram feitas três revisões, uma de cada vez, com agentes do ECC: segurança (security-reviewer), arquitetura (architect) e acessibilidade (a11y-architect). Todas foram feitas só pela leitura do código do branch `feature/modelo-vendavel`. Os achados de cada uma foram conferidos no código antes da correção.

| Revisão | Resultado | Correções |
|---|---|---|
| Segurança | Nenhum crítico, 2 altos, 6 médios, 8 baixos, 1 informativo | Commit `3f97354` |
| Arquitetura | 5 de prioridade alta, 8 médios, 4 baixos | Commit `2140812` |
| Acessibilidade (WCAG 2.2 AA) | Nenhum que bloqueie o uso, 3 graves, 14 moderados, 3 leves | Commit "Fase 4: correções da revisão de acessibilidade" |

## 1. Segurança

### Corrigido

| Sev. | Achado | Correção |
|---|---|---|
| Alto | Pedido de OCR vindo do Redis aceitava qualquer caminho e permitia injeção de opção no `ocrmypdf` (`--plugin` carrega código) | Caminhos só dentro de `ACERVIUM_OCR_RAIZ_*`. Saída existente nunca é sobrescrita. Idioma validado. `--` antes dos caminhos. Proibidos `--plugin`, `--tesseract-config`, `--user-words` e `--user-patterns`. |
| Alto | Resultado de OCR aceito sem autenticidade (envenenaria a busca) | Pedido e resultado assinados com HMAC (`ACERVIUM_OCR_CHAVE`), com o mesmo vetor em PHP e Python. Só é aceito resultado de pedido feito pelo servidor. O worker não inicia sem chave e pastas configuradas. |
| Médio | Corrida entre justificar ou gravar OCR e certificar | `lockForUpdate` dentro de transação |
| Médio | Hash, assinatura e carimbo atribuíveis em massa | Retirados da atribuição em massa; só a certificação grava (`forceFill`) |
| Médio | Dossiê de outro órgão visível em instalação multi-órgão | Permissão também por `orgao_id`, com teste |
| Médio | Usuário desativado com sessão aberta alterava a configuração | Exige `ativo` |
| Médio | GETs de dossiê sem limite de requisições | `throttle:120,1` |
| Médio | Protótipo: título do processo e códigos sem escape | `esc()` |
| Baixo | Mensagem malformada derrubava o worker; QR com caractere não ASCII derrubava a leitura; resultado recusado se perdia; PDF inteiro carregado na memória; secretaria desconhecida ignorada; CPF no termo de busca ia para a auditoria | Tratamento de erro, comparação em bytes, registro na auditoria, hash em fluxo, 422, números mascarados |

### Pendente

| Achado | O que fazer |
|---|---|
| A imutabilidade depende de eventos do Eloquent; `query()->update()` passaria por cima | Gatilhos no MariaDB contra UPDATE/DELETE em volume certificado, ou usuário de banco sem UPDATE nas tabelas do acervo |
| Concorrência na juntada e na correção de metadado vira erro 500 (o banco impede duplicar) | `lockForUpdate` no dossiê ou no volume |
| QR com assinatura de 64 bits, sem expiração nem órgão | Documentado; opcionalmente incluir o órgão e a data no QR |
| Chave HMAC de demonstração no protótipo | Só demonstração; o protótipo não vai para produção |

## 2. Arquitetura

### Corrigido (prioridade alta)

| Achado | Correção |
|---|---|
| Certificava o arquivo bruto do scanner, não o PDF/A do OCR (fere D4) | `volumes.caminho_pdfa`, gravado só quando a saída é a pedida pelo servidor. A certificação exige o PDF/A. |
| Código de dossiê único no sistema inteiro (dois municípios colidiriam) | Único por órgão; consultas dentro do órgão do usuário |
| Correção de metadado (nova versão) não aparecia para quem consulta | `Volume::metadadosVigentes()` usado pela API |
| Configuração do assinador ignorada | Escolha pela configuração, com erro claro fora de "teste" |
| Peça de volume certificado editável | Bloqueada |

### Pendente (em ordem de prioridade)

| # | Item | Recomendação |
|---|---|---|
| 1 | Artefato certificado completo | Assinatura PAdES grava dentro do PDF: trocar `Assinador` para PDF de entrada e PDF de saída, calcular o hash depois da assinatura e gravar com bloqueio pelo prazo da classe (`ArmazenamentoAcervo`, `retencao_ate`). Tirar assinatura e carimbo de dentro da transação (estado "certificando" e um job). |
| 2 | Multi-órgão explícito | Middleware de órgão, escopo global por `orgao_id`, `orgao_id` na auditoria e nas unidades de trabalho, fim do "primeiro órgão" como padrão. Fazer antes de haver dados reais. |
| 3 | Orquestração confiável | Tabela `ocr_pedidos` (status, tentativas), `BLMOVE` com reentrega, contrapressão no worker, consumidor de longa duração ou Horizon (Linux), caminhos de objeto (S3) no contrato em vez de caminhos de disco |
| 4 | Busca e auditoria em escala | Filtro de acesso compartilhado entre drivers, eventos de indexação, OpenSearch com analisador pt-BR (o `LIKE` atual não escala). Auditoria por órgão, assíncrona e ancorada por dia. |
| 5 | Banco e legado | Gatilhos de imutabilidade. Comando `acervium:migrar-legado` (`series` para `classes`, `documentos` para dossiê avulso com um volume) e aposentadoria das tabelas antigas. |
| — | Menores | Serviço que preenche os 13 metadados a partir da classe; `folhas_lidas` na separação; confiança do OCR via hOCR (hoje é nula, então o limite não tem efeito real); renomear `pecas.pagina_*` para folha; unicidade de classe base no MariaDB. |

## 3. Acessibilidade (WCAG 2.2 AA)

### Corrigido

| Sev. | Achado | Correção |
|---|---|---|
| Grave | Conferência: confirmar campo só pela tecla Enter | Botão "Confirmar" por linha, com nome acessível; Enter continua como atalho |
| Grave | Confirmação sem anúncio; situação desatualizada ao editar | Anúncio por `#toast` (`role=status`); a linha volta a "A confirmar" e o botão Aprovar desabilita |
| Grave | Foco caía no `body` quando o botão focado ficava desabilitado ou sumia | Foco levado ao próximo controle útil (níveis, visualizador, título da conferência) e anúncio da nova posição |
| Moderado | `fieldErr` apagava as dicas do campo e nunca limpava o erro | Acrescenta ao `aria-describedby` e limpa `aria-invalid` ao digitar |
| Moderado | Explicação do rádio desabilitado com contraste de 3,4:1 | Só o controle e o nome ficam esmaecidos |
| Moderado | "!" de bloqueado com `aria-label` em `span` | Texto visível só para leitor de tela |
| Moderado | Busca sem anúncio do resultado | Anuncia "Folhas N" |

### Pendente (moderados e leves)

- Visualizador com `role="img"` e setas: passar para `role="group"` com `aria-roledescription`.
- Regiões `aria-live` recriadas a cada `render()`: centralizar os anúncios no `#toast`.
- Grupos anunciados duas vezes (`fieldset` com `role="radiogroup"`): usar só o `fieldset`. Em "De onde vêm as páginas", trocar por `fieldset` com `legend`.
- Nome acessível longo em rádios e checkboxes com dica dentro do `label`: usar `aria-labelledby` e `aria-describedby`.
- Range de confiança grava a cada tecla: gravar no `blur` e acrescentar `aria-valuetext`.
- Profundidade da árvore só visual: usar `ul/li` ou texto oculto "nível 2", e um único atributo de estado (`aria-pressed`).
- Tabela de campos da conferência sem `caption`; `th` sem `scope="col"`.
- Capas: re-render a cada `change` de texto; QR com rótulo genérico; `aria-live` na pré-visualização inteira; `h3` sem `h2`.
- `aria-current` em volumes, onde o certo é `aria-pressed`; legenda "* obrigatório" no topo dos formulários; aviso de rascunho ao trocar o modelo.

## Observação

As revisões leram o código; nenhuma rodou leitor de tela, navegador nem testes de carga. Os testes automatizados cobrem as regras do backend e o fluxo do protótipo. A suíte do navegador (Playwright) precisa ser rodada de novo depois das correções de acessibilidade, porque o servidor local estava parado quando elas foram aplicadas.
