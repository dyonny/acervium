# Análise de lacunas: repositório × briefing do modelo vendável

- **Briefing:** `acervium-briefing-orca.txt` (versão de 25/11/2026)
- **Branch:** `feature/modelo-vendavel`, criado a partir de `destino-no-acervo` (PR #1, ainda aberto)
- **Data da análise:** 25/11/2026
- **Escopo:** protótipo (`prototipo/index.html`, 1.406 linhas), backend Laravel (`backend/`), docs, testes e CI. Ficaram de fora as cópias antigas `prototipo/acervium.html(.bak)` e o worktree em `.claude/`.

Os números de linha do protótipo referem-se ao commit `3e197be`. Os caminhos do backend são relativos a `backend/`.

**Legenda:** **existe**: atende ao briefing. **parcial**: existe em parte ou só simulado no protótipo. **não existe**. **conflita**: existe, mas contradiz uma decisão do briefing.

## 1. Resumo

| Área | Situação |
|---|---|
| Marca Acervium | Já aplicada. "Acervia" só aparece em dois commits antigos (`ed799de`, `be53086`). |
| D1 Modelo de organização | Não existe. A navegação é uma árvore fixa até a caixa. |
| D2 OCR padrão e IA opcional | **Conflita.** Não há OCR. A IA está dentro do fluxo principal. |
| D3 Hierarquia com dossiê, volume, peça e página | **Conflita.** O acervo hoje é Fundo › Série › Caixa › Documento. |
| D4 Volume PDF/A imutável e juntadas | Parcial. Certifica por documento; não há juntada. |
| D5 Stack | Parcial. Faltam Redis/Horizon, Python, S3 com WORM, Scout/OpenSearch e MariaDB. |
| Modelo de dados da seção 4 | Faltam dossiês, volumes, peças, páginas, juntadas, classes, lotes e empréstimos. |
| Configuração por cliente | Não existe. Faltam as abas Organização, OCR e IA. |
| Captura (3 modos, QR, pipeline, OCR) | Quase toda inexistente; o que há é parcial e simulado. |
| Permissão no servidor e 404 igual | **Existe** e tem teste. Precisa ser estendida às novas entidades. |

## 2. Decisões D1 a D5

| Item | Status | Evidência | O que falta |
|---|---|---|---|
| D1 Pastas, metadados ou híbrido | não existe | Não há `organization_model` no backend. No protótipo, a árvore é fixa até a caixa (commit `f37212b`). | Enum `folders`/`metadata`/`hybrid` (padrão `hybrid`), configuração por órgão e visões que mudam com o modelo, sem mover arquivo. |
| D2 OCRmyPDF + Tesseract padrão, IA opcional | conflita | Etapa `['ia','Leitura e IA']` (ETAPAS, :691). "Metadados sugeridos pela IA" (:521). Origem "IA" nos 13 metadados (:605). Tela "Busca com IA" (:950, menu :1302). A IA sugere tipo em V.captura (:926–930) e marca dados pessoais em V.lai (:1000). Nenhuma menção a OCR no protótipo nem no backend. | Etapa OCR própria. IA como módulo opcional desligado. Busca comum como padrão. |
| D3 Órgão › Secretaria › Série › Processo/Dossiê › Volume › Peça › Página | conflita | `CLAUDE.md`: "Fundo > Série documental > Caixa > Documento". Protótipo :703 ("Todo lote nasce com endereço: fundo › série › caixa › ano"), `planoCaixa`, `CAP_CX=1000`, loteModal "Caixa no acervo" (:1148). Migrações: `documentos.caixa_id` e `caixas.serie_id`. | Remodelar com dossiê, volume, peça e página. A caixa vira unidade de trabalho. |
| D4 Volume PDF/A imutável, juntadas | parcial | Os metadados congelam ao certificar (:669, :981, :1353). "Qualquer correção gera nova versão" é só texto (:984). Não há juntada. | Certificar por volume, criar juntada (peça e arquivo novos) e versionar metadados de fato. |
| D5 Stack | parcial | `composer.json`: só laravel/framework 12 e tinker. `.env.example`: sqlite, fila `database`, disco `local`, `AWS_DEFAULT_REGION=us-east-1`. `deploy/env.producao.example`: mysql, fila `sync`. `deploy/instalar.sh`: MySQL via WordOps. `CLAUDE.md`: "Meilisearch ou OpenSearch". | Redis + Horizon, worker Python, disco S3 em região BR com object lock, Scout + OpenSearch, MariaDB e documentação de cada um. |

## 3. Configuração por cliente (seção 3)

Hoje V.configuracoes (:1074) tem as abas Geral, Armazenamento, API e avisos, Integrações e Assinatura digital. O backend não tem tela nem tabela de configurações.

| Item | Status | Evidência | O que falta |
|---|---|---|---|
| 3.1 Modelo de organização | não existe | — | Rádio com os 3 modelos, híbrido marcado. |
| 3.2 Ordem das pastas virtuais | não existe | — | Níveis reordenáveis. |
| 3.3 Estrutura do órgão | parcial | `CFG.geral` (:1077) só tem nome, CNPJ e e-mail. Fundos fixos em `database/seeders/EstruturaSeeder.php`. | Cadastro de secretarias, autarquias e Câmara. |
| 3.4 Plano de classificação e temporalidade | parcial | V.gestao (:932–938) mostra árvore e tabela só para leitura, geradas de TIPOS. Não cita CONARQ nem CPAD. | Carga do modelo CONARQ (atividades-meio) e ajuste pela CPAD. |
| 3.5 Campos obrigatórios por tipo | não existe | TIPOS (:468) e `tipos_documentais` não têm campos por tipo. | Campos em JSON validado. |
| 3.6 Regras de arquivamento automático | não existe | — | Motor de regras "se tipo então série e prazo". |
| 3.7 Modo padrão de separação | não existe | — | Configuração que pré-seleciona o modo no Novo Lote. |
| 3.8 Política de IA | não existe | Só a frase "Dados pessoais são mascarados…" (:952). | Módulos desligados por padrão; lista "nunca sai do servidor" com sigilosos e saúde marcados. |
| 3.9 Limite de confiança | parcial | Texto fixo "Conferir: abaixo de 85%" (:930). | Parâmetro configurável. |

## 4. Modelo de dados (seção 4)

Migrações em `database/migrations/`. Models existentes: Orgao, Fundo, Serie, Caixa, Documento, TipoDocumental, Auditoria e User. Não há `app/Policies`: o acesso está em `app/Support/Acesso.php` e `config/acervium.php`.

| Tabela | Status | Situação atual | O que falta |
|---|---|---|---|
| orgaos | parcial | `2026_11_24_000001`: nome, sigla, uf, demonstracao | tipo (prefeitura, câmara, autarquia), cnpj, municipio |
| secretarias (fundos) | parcial | `…000002_create_fundos`: orgao_id, nome, sigla, nome_curto | ativa |
| classes | não existe | O plano está espalhado em `series.codigo_classe` e `tipos_documentais.classificacao/temporalidade/destinacao` (strings) | Tabela com pai_id, prazos corrente e intermediário, destinação e valor_historico |
| tipos_documentais | parcial | `…000003`: codigo, nome, cor, classificacao, nivel_acesso_padrao, contem_dados_pessoais, temporalidade, destinacao | classe_id, campos obrigatórios (JSON) e perfil de digitalização |
| series | fora do briefing | `…000004`: fundo_id, tipo_documental_id, codigo_classe | Reavaliar diante de `classes` (ver seção 15, P2) |
| dossies | não existe | `documentos` (`…000006`) faz esse papel | natureza, numero, interessado, assunto, sigilo, dado pessoal, dado de saúde, legal_hold |
| volumes | não existe | Hash e situação ficam em `documentos` | Tabela inteira, com os 13 metadados do Decreto |
| pecas | não existe | — | Tabela inteira |
| paginas | não existe | `documentos.paginas` é só um contador | Tabela inteira (folha, lado, verso em branco, texto OCR, confiança, perfil) |
| juntadas | não existe | — | Tabela inteira |
| caixas | parcial / conflita | `…000005`: serie_id, codigo, deposito, estante, prateleira | orgao_id, secretaria_id, codigo_qr, situação e movimentações; deixar de pertencer à série |
| lotes | não existe | Só no protótipo (LOTES, :692) | Tabela com modo_separacao imutável |
| emprestimos_originais | não existe | Só um toast (:1360) | Tabela |
| auditoria | parcial | `…000008` com cadeia de hash. `Auditoria::ACOES` tem login, logout, listado, visualizado, negado e não encontrado. | Ações de baixar, alterar metadado, exportar, pedir descarte e mudar configuração |

## 5. Modos de entrada (seção 5)

| Item | Status | Evidência | O que falta |
|---|---|---|---|
| Botão "Capturar" com 3 modos | não existe | V.digitalizacao (:919) tem os botões "Novo lote" e "Novo documento" | Um botão com os três modos |
| 5.1 Novo Lote com modo de separação | parcial / conflita | loteModal (:1138–1165): fundo, série, ano, caixa no acervo, caixa física, material, folhas e origem | Modo (separadores ou IA, imutável), operador, faixa de anos, caixa como origem de trabalho; modo IA desabilitado sem o módulo |
| 5.2 Novo Processo | não existe | — | Número, ano, interessado, assunto, volumes, folhas e capas |
| 5.3 Novo Documento | parcial | loteModal com `modo='doc'` (:1140) | Upload, sugestão por regras e confirmação; virar dossiê avulso |

## 6. Capas e separadores QR (seção 6)

| Item | Status | Evidência | O que falta |
|---|---|---|---|
| Etiqueta, capas e separadores (6 tipos) | não existe | Só o texto "Cada caixa tem etiqueta com QR code" (V.fisico, :890) | Gerador com pré-visualização imprimível |
| QR com JSON assinado por HMAC | não existe | O único HMAC é o dos webhooks (:1090) | Assinatura e verificação; leitura com pyzbar no worker |

## 7. Pipeline de captura (seção 7)

| Item | Status | Evidência | O que falta |
|---|---|---|---|
| Etapas 1–11 | parcial / conflita | ETAPAS tem 6 colunas: Preparação, Captura, Leitura e IA, Conferência, Certificação, Concluído (:691) | Recebimento, abertura, controle de imagem, separação, OCR, classificação e arquivamento |
| Controle automático de imagem | parcial (simulado) | Lote L-0414 "14 páginas abaixo de 300 dpi", botão "Devolver páginas" (:697, :733, :920) | Inclinação, corte e página dupla |
| Conferência pelo teclado | parcial | Atalhos `data-fk` (:1352) | Enter confirma, Tab corrige o campo |
| Fila Redis/Horizon e workers Python | não existe | Só a tabela `jobs` padrão | Tudo |
| Estação que tolera queda de internet | parcial (simulado) | "Estação offline (Saúde)… 312 pág. na fila" (:518, :729, :923) | Implementação real (fora do protótipo) |

## 8. OCR (seção 8)

| Item | Status | Evidência | O que falta |
|---|---|---|---|
| OCRmyPDF + Tesseract (por, PDF/A-2, `--optimize 1`) | não existe | Só citado no `CLAUDE.md` | Worker Python, comando base, paralelismo por núcleo |
| Texto e confiança por página | não existe | — | `paginas.texto_ocr`, `paginas.confianca_ocr` |
| Registro de versão, idioma e data no volume | não existe | — | Colunas no volume |
| Provedores intercambiáveis (PaddleOCR, API) | não existe | — | Interface de provedor; todos desligados |

## 9. Requisitos legais (seção 9)

| Item | Status | Evidência | O que falta |
|---|---|---|---|
| 9.1 Os 7 perfis do Anexo I | conflita (reduzido) | Só 3 opções de material (:921, :1150). Não há monocromático, cinza nem RGB. | 7 perfis definidos pelo tipo documental e gravados na página |
| 9.2 Os 13 metadados | parcial | `metadados(d)` (:604–608), `camposPendentes` (:617), "13 de 13" (:981). Só no protótipo e por documento. | Gravar no volume, no backend, e bloquear certificação com campo vazio |
| 9.3 Equivalência (ICP + Anexo I + II) | parcial | Assinatura e-CNPJ em HSM só como configuração (:1092) | PAdES com certificado de teste |
| 9.4 / 9.6 Descarte e eliminação | parcial | V.gestao (:934–936): lista LE-2026/07, edital e termo | Bloqueio real de permanentes e valor histórico; nada é descartado automaticamente |
| 9.8 LAI | parcial | V.lai (:996): prazos 20+10, tarja manual (:1000) | Graus de sigilo e tarja automática |
| 9.9 LGPD (mascaramento) | parcial | V.sigilo (:1026); mascaramento só como texto (:952) | Mascaramento real antes de qualquer envio externo |
| 9.10 Níveis de assinatura | parcial | gov.br ouro/prata (:726, :1091), e-CNPJ (:1092) | Modelar simples, avançada e qualificada |

## 10. Regras de negócio (seção 10)

| Regra | Status | Evidência | O que falta |
|---|---|---|---|
| 1 Numeração igual ao papel, verso em branco | não existe | — | `paginas.numero_folha`, `lado`, `verso_em_branco` |
| 2 PDF nunca alterado; versão de metadado com motivo | parcial (texto) | :984 | Tabela de versões |
| 3 Metadados do Decreto no volume | conflita | Hoje ficam no documento (:604) | Mover para o volume |
| 4 Folha fora do padrão na posição original | não existe | — | Marcador e inserção na posição |
| 5 Declaradas × lidas bloqueia certificação | não existe | — | Regra, justificativa e teste |
| 6 Descarte nunca automático; permanentes bloqueados | parcial | Texto em :934; `ret:{perm:1}` em TIPOS | Regra no servidor e teste |
| 7 Bloqueio contra exclusão pelo prazo da classe | parcial (simulado) | `SERVIDOR.regraRetencao` (:554, :937) | Object lock real |
| 8 Auditoria de tudo | parcial | Backend registra login e visualização, com cadeia de hash | Baixar, alterar, exportar, pedir descarte, mudar configuração |
| 9 Permissão no servidor antes da busca; 404 igual | **existe** | `Api/DocumentoController::show` (:65–80), `Acesso::aplicar`, teste `test_detalhe_sigiloso_responde_igual_a_documento_inexistente` | Estender a dossiê, volume, página e ao índice de busca |

## 11. Busca e cuidados comerciais (seções 11 e 12)

| Item | Status | Evidência | O que falta |
|---|---|---|---|
| Resultado por folha, abrindo na página | não existe | V.busca (:947–952) e `GET /api/documentos` devolvem o documento | Texto por página e "Processo X, vol. Y, fl. Z" |
| Texto completo tolerante a OCR + filtros | não existe | A API busca só no título | OpenSearch com analisador pt-BR |
| Dossiês por relação | não existe | — | Fornecedor, servidor, imóvel |
| Busca em linguagem natural só com IA ligada | conflita | "Busca com IA" é tela padrão (:950) | Esconder sem o módulo |
| Exportação completa (PDF/A + JSON/XML, BagIt) | parcial (simulado) | Toast em :1380 | Gerador real |
| Boletim de medição | parcial (simulado) | V.medicao (:940–946) | Detalhar por secretaria e modo de separação; preço do modo IA |
| Sigilosos e saúde nunca saem do servidor | parcial | Regras de exportação e réplica (:551, :612) | Valer também para os módulos de IA |
| Relatório de devolução do acervo | não existe | — | Relatório |

## 12. Backlog (seção 13)

| Nº | Item | Status |
|---|---|---|
| 1 | Contagem declarada × lida | não existe |
| 2 | Controle automático de imagem | parcial (simulado) |
| 3 | Conferência por amostragem | não existe |
| 4 | Painel de produtividade por operador e estação | parcial (valores fixos, :922) |
| 5 | Duplicatas | não existe (há só hash de importação) |
| 6 | Endereço físico e "onde está o original" | parcial (V.fisico, `caixas.estante/prateleira`, campo "Caixa física de origem") |
| 7 | Empréstimo com cadeia de custódia | parcial (só toast) |
| 8 | Legal hold | não existe |
| 9 | Dossiês por relação | não existe |
| 10 | Portal LAI com tarja automática | parcial (tarja manual) |
| 11 | Alertas de prazo | parcial |
| 12 | Estação sem internet | parcial (simulado) |
| 13 | App de celular | não existe (fica para depois) |
| 14 | Assistente de IA com aprovação | não existe (fica para depois) |

## 13. Testes e CI

| Suíte | O que cobre |
|---|---|
| `tests/Feature/AcessoDocumentosTest.php` | Matriz de perfis, escopo SQL, 404 igual, auditoria com cadeia de hash, busca, limite de login, cabeçalhos |
| `AuditoriaTest`, `AuditoriaPaginaTest` | Acesso à auditoria por perfil, filtros, integridade da cadeia |
| `BloqueioContaTest`, `RecuperacaoSenhaTest`, `GestaoUsuariosTest`, `UsuariosPaginaTest` | Conta, senha, gestão de usuários |
| `MenuPorPerfilTest`, `PaginasErroTest`, `PaginasPublicasTest`, `tests/Unit/*` | Menus, páginas de erro, páginas públicas |
| `e2e/tests/sistema.spec.js` (Playwright) | Login, protótipo exige sessão, menus, sair |
| `.github/workflows/testes.yml` | Backend (PHPUnit em SQLite), sintaxe do protótipo (`node --check`), navegador (Playwright) |
| **Faltam (Fase 3)** | Modelo de organização, bloqueio por contagem de folhas, imutabilidade do volume certificado, permissão antes da busca nas novas entidades, bloqueio de descarte de permanentes. Pest não está instalado (o projeto usa PHPUnit 11). |

## 14. Conflitos com decisões antigas e como resolver

| # | Conflito | Onde | Resolução |
|---|---|---|---|
| C1 | Hierarquia "Fundo > Série > Caixa > Documento" | `CLAUDE.md`; protótipo :703, :1148; migrações `caixas.serie_id`, `documentos.caixa_id` | Fase 1: `CLAUDE.md` passa a registrar D3. Fase 2: o protótipo usa dossiê › volume › peça › página. Fase 3: novas tabelas; `caixas.serie_id` vira opcional por migração reversível. |
| C2 | Destino do Novo Lote numa caixa do acervo (commit `3e197be`, PR #1) | :703–708, `destCurto`, loteModal | O destino passa a ser secretaria › série (classe) › dossiê. A caixa fica como origem física e unidade de trabalho; o lote herda dela secretaria, classe e anos. O PR #1 fica superado por este branch (ver P1). |
| C3 | IA no fluxo principal | :521, :605, :691, :926–930, :950, :1000, :1302, :1352 | A etapa "Leitura e IA" vira "OCR". Sugestões passam a vir das regras do cliente. "Busca com IA", modo IA do lote e sugestões de IA só aparecem com o módulo ligado (desligado por padrão). |
| C4 | 3 perfis de material em vez dos 7 do Anexo I | :921, :1150 | Os 7 perfis, definidos pelo tipo documental e gravados na página. |
| C5 | Certificação e 13 metadados por documento | :604, :1353; `documentos.hash_sha256/situacao` | Mover para o volume; a peça vira índice. |
| C6 | Stack em aberto ("Meilisearch ou OpenSearch", fila sync/database, SQLite/MySQL, S3 us-east-1) | `CLAUDE.md`, `.env.example`, `deploy/env.producao.example`, `deploy/instalar.sh` | Fase 1 fixa D5 no `CLAUDE.md`. Fase 3: `.env.example` com Redis, região BR e Scout. SQLite continua só nos testes. O deploy fica fora do escopo e é apenas documentado. |
| C7 | Nome "Acervia" | Só nos commits `ed799de` e `be53086` | Nenhuma ação: o histórico não é reescrito. |

## 15. Pontos que dependem de você

| # | Pergunta | Proposta padrão (sigo com ela se você não disser outra coisa) |
|---|---|---|
| P1 | O PR #1 (`destino-no-acervo`) leva a caixa como destino no acervo, o que conflita com D3. | Fechar o PR #1 sem merge. Este branch já contém o commit e o substitui. |
| P2 | Tabelas `fundos` e `series`. O briefing usa "secretarias (fundos)" e "classes". | Manter o nome `fundos` (o briefing aceita esse sinônimo) e criar `classes`. `series` continua existindo, sem nada apagado, até você aprovar a remoção. |
| P3 | Tabela `documentos`, que hoje sustenta o explorador e a API. | Não apagar. Criar dossiês e volumes ao lado e migrar o explorador. A remoção de `documentos` só acontece com sua autorização (regra 1.4). |
| P4 | Pest × PHPUnit. O briefing diz "Pest/PHPUnit". | Continuar com PHPUnit 11, que já está instalado e roda no CI, sem nova dependência. |
| P5 | Playwright na Fase 2: "no Playwright, não no meu Chrome". | Usar o Playwright de `e2e/`, com novos testes do protótipo. |

## 16. Plano das próximas fases

1. **Fase 1:** `docs/ESPECIFICACAO.md` (briefing em Markdown) e `CLAUDE.md` com D1 a D5 e a hierarquia nova. Um commit.
2. **Fase 2 (protótipo)**, um commit por tela:
   1. Configurações › Organização do acervo, com a navegação mudando conforme o modelo.
   2. Botão Capturar com os 3 modos e Novo Lote com o modo de separação.
   3. Tela do Processo (volumes, peças, visualizador na folha).
   4. Busca por folha.
   5. Gerador de capas e separadores QR.
   6. Fila de conferência com a contagem declarada × lida.
   7. Configurações › OCR.

   Testes em Playwright, sem erros no console.
3. **Fase 3 (backend)**, um commit por módulo: migrações e models da seção 4, configuração por órgão, worker Python de OCR, certificação com certificado de teste, auditoria e políticas, testes PHPUnit.
4. **Fase 4:** revisões uma por vez (security-reviewer, architect, a11y-architect) em `docs/revisao-modelo-vendavel.md`.

*As seções legais resumem normas para orientar o produto e não substituem parecer jurídico.*
