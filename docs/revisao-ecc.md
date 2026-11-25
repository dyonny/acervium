# Revisão ECC do protótipo Acervium v2.1

- **Arquivo revisado:** `prototipo/index.html` (765 linhas, commit `be53086`). Os números de linha (`l.NNN`) referem-se a esse commit.
- **Data:** 24/11/2026.
- **Agentes:** security-reviewer, architect, a11y-architect, performance-optimizer, spec-miner e planner.
- **Método:** leitura estática do código, sem execução em navegador nem leitor de tela. Os tempos de performance são estimativas por contagem de operações, não medições.
- **Escopo:** o protótipo não foi alterado. Os achados repetidos entre agentes foram fundidos num item só, com a origem indicada entre colchetes.

**Legenda das fontes:** [SEG] segurança, [ARQ] arquitetura, [A11Y] acessibilidade, [PERF] performance, [REQ] requisitos (spec-miner).

## Resumo

O protótipo cumpre bem o papel de demonstração. Os dados do usuário passam pela função `esc()` de forma consistente, não há `eval` nem `onclick` inline, a lista virtual funciona, o `<dialog>` é nativo e os contrastes de texto passam em 4,5:1.

Os problemas graves estão no **desenho que ele induz para a produção**:

- sigilo, permissões, MFA e auditoria existem só na tela;
- algumas regras de negócio contradizem a base legal ou o `CLAUDE.md`: sigilosos sem réplica, WORM fixo de 10 anos e metadados incompletos;
- há barreiras de acessibilidade que inviabilizam o uso por parte do público.

| Gravidade | Qtde. |
|---|---|
| Crítico | 12 |
| Alto | 20 |
| Médio | 22 |
| Baixo | 14 |

---

## Crítico

### C1. Sigilo e permissões só existem na interface [SEG, REQ, ARQ]
- **Local:** `DOCS` (l.346-354), `PERMS` (l.612), `passBase` (l.404), `pvHTML` (l.446), `openDoc`/`curDoc` (l.480, 721), `V.busca` (l.565-568).
- **Problema:**
  - Os 12.480 documentos, inclusive os sigilosos, são entregues ao navegador de qualquer perfil.
  - A permissão "Ver documentos sigilosos" não é aplicada em ponto nenhum. A prévia mostra título e metadados, a rota `#documento` abre qualquer id, e a busca com IA promete "só documentos que você pode ver" (l.568), mas não filtra nada.
  - Em produção, esse padrão vira vazamento em massa e IDOR.
- **Correção:**
  - Policies/Gates do Laravel por documento (órgão + unidade + acesso efetivo + perfil), aplicadas **dentro da consulta**, sem pós-filtro.
  - Resposta 404 para o que o usuário não pode ver.
  - Filtro de órgão e de acesso injetado no servidor também no OpenSearch.
  - Nunca enviar ao cliente metadados de sigilosos, nem o título.
  - Matriz de testes automatizados de autorização por perfil.

### C2. Exportação e pacote de auditoria aceitam sigilosos e dados pessoais [REQ, SEG, ARQ]
- **Local:** exportação em lote (l.719), pacote de auditoria (l.718), `exportAll` (l.~746), regra 3 de direcionamento (l.641), contagem do portal (l.592).
- **Problema:**
  - "Exportar PDF/A + manifesto" não verifica o nível de acesso.
  - A regra "destinos de exportação só recebem público" é só texto.
  - A regra 3 não exige tarja aprovada, e o portal conta documentos que ainda aguardam tarja.
  - Isso viola a regra de armazenamento do `CLAUDE.md`, a LAI (art. 25) e a LGPD (art. 46).
- **Correção:**
  - O exportador (Drive, OneDrive, SFTP) e o portal leem **só** um bucket `acv-publico`, que contém apenas versões tarjadas com publicação aprovada.
  - Garantia estrutural pela credencial, não por um `if`.
  - Checagem por documento no momento da gravação (*fail closed*) e manifesto registrado.
  - Aprovação de duas pessoas para volume grande.
  - Teste automatizado provando que sigiloso e PII nunca chegam a um conector de exportação.

### C3. Documentos sigilosos ficam com uma única cópia [ARQ]
- **Local:** regra 1 (l.639: "Somente o destino principal. Bloqueado em réplicas e exportações.") e l.604.
- **Problema:** os documentos mais sensíveis seriam justamente os sem réplica. Isso contradiz o `CLAUDE.md` (principal e réplica no Brasil, ambos WORM) e o art. 6º do Decreto 10.278.
- **Correção:**
  - Sigiloso e dado pessoal vão para **principal e réplica** no Brasil (WORM, cifrados com chave por órgão) e **nunca** para destino de exportação.
  - A proibição recai sobre a exportação, não sobre a réplica.

### C4. Retenção WORM fixa em 10 anos [ARQ, REQ]
- **Local:** conector S3 (l.657: "modo compliance de 10 anos"), eliminação (l.554: "após o bloqueio de 10 anos").
- **Problema:**
  - Folha de pagamento (52 anos) e documentos de guarda permanente perdem a proteção aos 10 anos.
  - Já prazos menores (cadastro de benefício, 5 anos) ficam impedidos de eliminação legal.
- **Correção:**
  - `retain_until` calculado por documento a partir da temporalidade estruturada.
  - Para prazo que depende de evento, reter pelo piso e estender quando o evento ocorrer.
  - Para guarda permanente, janela renovada por job anual.
  - Carência de 30 a 90 dias em modo *governance*, seguida de conversão para *compliance*.
  - Legal hold independente (ver plano v3).
  - *Crypto-shredding* para eliminação antecipada exigida pela LGPD.

### C5. Metadados do Decreto 10.278 incompletos e integridade simulada [ARQ, REQ]
- **Local:** tabela de metadados (l.588), cadeia de autenticidade (l.582-586), selo (l.576, 579), `verify` (l.744).
- **Problema:**
  - Faltam dois dos 13 metadados: **hash (checksum)** e **data e local da digitalização**. O local aparece no lugar.
  - Gênero ("Textual") e responsável ("Ana Pereira") são fixos.
  - A data de produção tem só o ano.
  - Hash e carimbo do tempo são **iguais para todos os documentos**, e o selo mostra 21/11/2026 até em documento de 2005.
  - "Verificar autenticidade" só confere se o selo está na tela.
- **Correção:**
  - Os 13 campos em `metadados_decreto`, cada um com origem (IA ou humano) e confirmação, congelados na versão certificada.
  - Certificação bloqueada se faltar campo ou confirmação.
  - Hash do arquivo final assinado guardado no banco e no manifesto.
  - Verificação no servidor: recálculo do hash, cadeia ICP-Brasil e carimbo do tempo.

### C6. Não existem os graus de sigilo da LAI [REQ, ARQ]
- **Local:** acesso por tipo documental (l.333-344), tela de sigilo (l.606-610), prontuário (l.340).
- **Problema:**
  - "Sigiloso" vem do tipo documental e mistura sigilo classificado (art. 24: reservado 5 anos, secreto 15, ultrassecreto 25) com informação pessoal (art. 31, até 100 anos).
  - Não existe o Termo de Classificação de Informação (TCI) nem a autoridade competente por grau.
  - No prontuário, os "100 anos" de restrição de acesso aparecem como prazo de guarda.
  - Não há exceção por documento (INV-13).
- **Correção:**
  - Tabelas separadas `classificacoes_sigilo` (grau, fundamento, autoridade, TCI, prazo, reavaliação) e `informacao_pessoal` (categorias, base legal, `restrito_ate`).
  - Acesso efetivo calculado a partir das duas; o tipo documental só sugere o padrão.
  - Temporalidade separada do prazo de acesso.
  - Ato formal de classificação por autoridade (LAI art. 27-28; Dec. 7.724).

### C7. Confirmação em duas etapas aceita qualquer código [SEG, ARQ]
- **Local:** `reauth()` (l.653-654); usada em certificar lote (l.724), exportar tudo (l.~746), trocar o destino principal (l.752) e alterar sigilo (l.720).
- **Problema:**
  - A verificação é um regex no navegador.
  - A certificação não amarra a aprovação humana aos bytes que serão assinados.
  - Quem pede a mudança de sigilo pode, em tese, aprová-la.
- **Correção:**
  - Step-up no servidor (TOTP, WebAuthn ou gov.br) com token de elevação curto, de uso único e vinculado à ação e aos parâmetros.
  - `lotes_assinatura` com raiz Merkle dos hashes aprovados; o serviço de assinatura só assina o que consta nela.
  - Segregação de funções entre quem solicita e quem aprova.

### C8. Auditoria é uma lista fixa [SEG, REQ, ARQ]
- **Local:** `AUD` (l.383), tela de auditoria (l.621-623).
- **Problema:**
  - O "registro encadeado" é só texto.
  - Abrir documento, buscar por CPF, exportar, certificar, revogar chave ou acesso, trocar destino e falhar no MFA não geram evento.
  - Os horários não têm ano nem fuso.
  - O relatório de acesso a dados pessoais (LGPD art. 37) não tem base.
- **Correção:**
  - Tabela `auditoria_eventos` append-only: seq por órgão, UTC, ator, ação, alvo, finalidade, IP e `request_id`, com `hash = SHA256(prev_hash || json)`.
  - Usuário do banco com só INSERT e SELECT, mais trigger que bloqueia UPDATE e DELETE.
  - Âncora diária assinada no WORM.
  - Registro de acessos em tabela separada.
  - Teste de arquitetura que falha se um caso de uso não auditar.
  - Acesso do suporte por *break-glass* aprovado pela prefeitura.

### C9. Não existe isolamento por órgão (multi-tenant) [ARQ, SEG]
- **Local:** prefixo fixo `VSR-` (l.351), troca de órgão só visual (l.285, 747), dados sem órgão em toda parte.
- **Problema:** nada separa uma prefeitura da outra. A deduplicação por hash (l.526) sem escopo revelaria a existência de documento em outro município.
- **Correção:**
  - `orgao_id` como primeira coluna de índices e chaves únicas.
  - Global scope obrigatório (trait `PertenceAOrgao`) e testes que falham sem o filtro.
  - Prefixo por órgão no bucket, chave KMS por órgão e routing por órgão no OpenSearch.
  - `UNIQUE(orgao_id, sha256, tipo)`.

### C10. Dados completos no cliente: modelo incompatível com API e com escala [PERF, ARQ]
- **Local:** `DOCS` (l.346-354), `compute` (l.411-414), `sideHTML` (l.416-418), `drawList` (l.441-445), Ctrl+A (l.475), `EX.sel` (l.401).
- **Problema:**
  - Tudo depende de `F[idx]` estar na memória: contadores, histograma, total, seleção, `aria-setsize` e altura do scroll.
  - Com milhões de registros, isso não cabe na memória e cada filtro vira varredura O(n).
- **Correção:**
  - Cache esparso de páginas com acesso assíncrono e linhas-esqueleto.
  - API com `{itens, cursor, total_aproximado}`; facetas e histograma numa única agregação.
  - Seleção como especificação de consulta ("todos do filtro X menos estes ids"), com ações em lote como jobs.
  - `aria-setsize="-1"` quando o total for desconhecido.

### C11. Documento só abre com duplo clique, e a prévia some abaixo de 1280 px [A11Y]
- **Local:** l.706 (`if(e.detail===2){openDoc(idx)...}`), l.264 (`.pv{display:none}`), l.451.
- **Problema:**
  - O duplo toque do VoiceOver e do TalkBack gera `detail=1`.
  - Quem usa toque, voz ou switch não consegue abrir o documento.
  - Em notebook, tablet e celular, o único botão "Abrir documento" fica escondido junto com a prévia.
  - Critérios WCAG 2.1.1, 2.5.1 e 4.1.2.
- **Correção:**
  - Botão ou link "Abrir" explícito em cada linha e cartão, com nome que inclua o título.
  - Prévia em painel ou diálogo quando a coluna estiver oculta.
  - Manter Enter.

### C12. Visualizador sem conteúdo textual [A11Y]
- **Local:** l.576-580 (`.paper role="img"`), l.540 e 583 (PDF/A-2b).
- **Problema:** o documento aparece como imagem com uma frase. PDF/A-2b escaneado não tem tags nem texto, então o conteúdo do arquivo público fica inacessível a quem usa leitor de tela (WCAG 1.1.1 e 1.3.1; eMAG; LBI).
- **Correção:**
  - OCR com camada de texto, de preferência PDF/A-2a ou PDF/UA com tags.
  - Visualização "texto" ao lado da imagem.
  - Na versão pública, tarja aplicada também no texto ("[dado pessoal omitido]").
  - Validação com PAC.

---

## Alto

### A1. Webhooks e conectores: SSRF quando houver backend [SEG, ARQ]
- **Local:** `hookModal` (l.671-675), `connectModal` (l.655-662, campo Endpoint e botão "Testar").
- **Problema:**
  - O bloqueio de rede interna é um regex sobre o texto do endereço, rodando no cliente.
  - Passam IPv6 (`[::1]`, `::ffff:127.0.0.1`), IP decimal ou hex, `0.0.0.0`, `100.64/10`, domínios que resolvem para IP interno, DNS rebinding, redirecionamentos e `user:pw@`.
  - O "Testar conexão" de S3 e SFTP deixa o servidor varrer a rede interna.
- **Correção:**
  - Validar no servidor sobre o **IP resolvido**, fixando esse IP na conexão.
  - Saída por proxy ou rede isolada.
  - Não seguir redirecionamentos, só porta 443, sem userinfo, com timeout e limite de resposta.
  - Revalidar a cada entrega.
  - Allowlist de hosts de provedores e verificação de host key no SFTP.

### A2. Chave de API e segredo de webhook gerados no navegador [SEG, ARQ]
- **Local:** `randKey` (l.395), `keyModal` (l.666-670), `HOOKS` e l.675, tabela (l.647).
- **Problema:**
  - O design induz a gerar segredos no cliente.
  - O prefixo exibido inclui 4 caracteres do segredo.
  - O toast manda "guardar o segredo mostrado na tabela", mas a tabela mostra o segredo truncado.
  - O HMAC não leva timestamp, o que permite replay.
  - O ExternalId do S3 é gerado pelo cliente a cada renderização.
- **Correção:**
  - Gerar no servidor com CSPRNG de 256 bits ou mais.
  - Chave de API: guardar só o HMAC e exibir uma vez, com id público separado do segredo.
  - Segredo de webhook: guardar cifrado (KMS) e exibir uma vez em modal.
  - Assinar `timestamp.body`, incluir `event_id` e permitir rotação com sobreposição.
  - ExternalId persistido por órgão.

### A3. CPF e dados pessoais sem minimização [SEG, ARQ, REQ]
- **Local:** busca do topo (l.293: "Buscar documento, nome, CPF…"), l.578-580, l.605.
- **Problema:**
  - Buscar por CPF é tratamento de dado pessoal sem finalidade nem registro.
  - O CPF pode ir para URL, logs e índice.
  - A tarja é só visual; a remoção "do texto pesquisável" não tem mecanismo.
- **Correção:**
  - Campo `cpf_hmac` (HMAC por órgão) para busca exata, exibição mascarada e "revelar" com justificativa registrada.
  - Versão pública redigida no servidor (texto removido ou rasterizado) e índice público separado do interno.
  - Nunca colocar PII em URL ou log.

### A4. IA sem definição de onde roda [ARQ, REQ]
- **Local:** busca com IA (l.570), classificação na captura (l.547).
- **Problema:** o conteúdo de documentos sigilosos ou pessoais poderia sair do Brasil (LGPD art. 33). O mascaramento "antes do envio" (l.570) é só texto.
- **Correção:**
  - Modelo hospedado no Brasil ou próprio.
  - Sigilosos excluídos.
  - Mascaramento no servidor e registro do que foi enviado.
  - Ver o assistente de IA no plano v3.

### A5. Sem CSP e com fontes de terceiro [SEG, PERF]
- **Local:** l.7-9 (Google Fonts), scripts inline (l.275, 304).
- **Problema:**
  - Sem CSP, um XSS futuro executa sem barreira.
  - O CSS externo bloqueia a primeira pintura (estimativa de 100 a 400 ms).
  - O IP de servidores e cidadãos vai para o Google, o que contradiz "dados só no Brasil".
- **Correção:**
  - Fontes WOFF2 locais.
  - JS em arquivos externos.
  - CSP `script-src 'self'`, `object-src 'none'`, `frame-ancestors 'none'`, além de HSTS, `Referrer-Policy: no-referrer` e Trusted Types.

### A6. `/verificar/{hash}` e deduplicação por hash revelam existência [SEG, ARQ]
- **Local:** API (l.645), importação (l.526-536).
- **Problema:** quem já tem um arquivo descobre se ele existe no acervo, inclusive se for sigiloso ou de outra secretaria.
- **Correção:**
  - Exigir código verificador junto com o hash.
  - Resposta mínima e idêntica para "não existe" e "sigiloso".
  - Rate limit e captcha.
  - Deduplicação por órgão, respeitando permissões.

### A7. Estados de documento misturados num campo só [ARQ]
- **Local:** `st` (l.343, 350).
- **Problema:** certificação (cert/conf), origem (legado) e publicação (tarja) ocupam o mesmo campo. Um documento não pode ficar ao mesmo tempo "certificado" e "aguardando tarja".
- **Correção:** três máquinas de estado independentes (processamento, certificação, publicação) mais o campo `origem` (digitalizado, nato-digital, legado).

### A8. Trocar o destino principal é um select [ARQ, A11Y]
- **Local:** l.637, 752-753.
- **Problema:**
  - Em produção, trocar o principal é migrar o acervo inteiro.
  - O select aplica a mudança no `change`; percorrer as opções com a seta já abre o diálogo de reautenticação (WCAG 3.2.2).
- **Correção:**
  - Fluxo assíncrono de migração (copiar, verificar, virar) com controle duplo.
  - O destino antigo continua até o fim da retenção.
  - Botão "Aplicar" explícito.

### A9. LAI sem fundamento obrigatório na negativa e sem recurso [REQ]
- **Local:** `laiModal` (l.679-680), l.381, l.593.
- **Problema:**
  - Negar o pedido não exige artigo nem informa prazo de recurso.
  - Não há fluxo de recurso (10 dias para recorrer, 5 para decidir, instâncias).
  - A justificativa da prorrogação não é validada, e um pedido pode ser prorrogado mais de uma vez.
- **Correção:**
  - `lai_pedidos` com `recebido_em`/`vence_em` em datas.
  - Fundamento e justificativa obrigatórios; prorrogação única.
  - `lai_recursos` com instâncias.
  - Revisão com tarja antes de enviar a resposta (LAI art. 11, 14-16).

### A10. Certificado vencido não bloqueia a certificação [REQ]
- **Local:** l.498, 649.
- **Problema:** o aviso de "vence em 4 meses" existe, mas nada impede certificar com o certificado vencido. A validação da assinatura (AdES/LTV) é simulada.
- **Correção:**
  - O serviço de assinatura recusa certificado vencido ou revogado (OCSP/CRL).
  - PAdES-LT/LTA com recarimbo periódico.
  - Alerta escalonado.

### A11. Sem segregação de funções [REQ, SEG]
- **Local:** matriz `PERMS` (l.612-615), fluxo de lotes (l.724), convite (l.681).
- **Problema:**
  - O mesmo usuário captura, aprova e certifica.
  - Um gestor pode conceder perfil superior ao seu.
  - Usuário com MFA pendente continua operando.
- **Correção:**
  - Regras de segregação (captura ≠ conferência ≠ aprovação de assinatura).
  - Concessão de perfil restrita por hierarquia.
  - MFA imposta no login.
  - Convites com token de uso único e domínio institucional.

### A12. Autorização de eliminação incompleta [REQ]
- **Local:** fluxo de eliminação (l.554), perfil Comissão (l.612).
- **Problema:** falta a autorização da instituição arquivística pública competente (Lei 8.159 art. 9º; Res. CONARQ 40/2014). Nada impede que guarda permanente entre na lista (INV-06), e a lista não verifica legal hold.
- **Correção:**
  - Lista de eliminação com checagem automática: destinação = eliminação, prazo vencido, sem legal hold e sem pedido LAI aberto.
  - Etapa de autorização registrada.

### A13. Lacunas de LGPD [REQ]
- **Local:** ausentes no protótipo.
- **Problema:** não há encarregado (DPO), base legal por tratamento, RIPD, atendimento ao titular nem comunicação de incidente (LGPD arts. 7, 11, 18, 38, 41 e 48).
- **Correção:** módulo de privacidade com registro das operações de tratamento, canal do titular e playbook de incidente.

### A14. Lista virtual recria todos os nós a cada frame [PERF, A11Y]
- **Local:** `drawList` (l.439-445), scroll (l.467), `setAct` (l.477).
- **Problema:**
  - Cada frame de rolagem refaz `innerHTML` com 30 a 34 linhas, cerca de 400 nós. Estimativa de 3 a 8 ms no desktop e mais de 16 ms em celular modesto.
  - O overscan de 10 linhas só encarece.
  - Cada seta renderiza duas vezes (scroll programático mais chamada direta).
  - Para o leitor de tela, os `option` recriados quebram o `aria-activedescendant`.
- **Correção:**
  - Redesenhar só quando a janela mudar.
  - Pool de nós reciclados, posicionados com `transform`.
  - Overscan de 3 a 4 linhas.
  - Flag de scroll programático.
  - Item ativo alternado só por classe.
  - Prévia com debounce de 50 a 100 ms.

### A15. Facetas varrem os dados 5 vezes por filtro, e a ordenação usa `localeCompare` [PERF]
- **Local:** `sideHTML` (l.416-418), `passBase` (l.404-410), `compute` (l.411-413).
- **Problema:**
  - São cerca de 62 mil chamadas e 125 mil strings temporárias por filtro, mais um sort com `localeCompare` que roda a cada filtro.
  - Estimativa de 15 a 40 ms por filtro no desktop e mais de 100 ms em hardware fraco.
- **Correção:**
  - String normalizada pré-calculada por registro.
  - Uma passada única que acumula todos os contadores.
  - `Intl.Collator` reutilizado, ou índices pré-ordenados.

### A16. Limite de altura do scroll virtual [PERF]
- **Local:** `$('#vin').style.height = F.length*52+'px'` (l.441).
- **Problema:** com 52 px por linha, o scroll quebra acima de cerca de 345 mil linhas no Firefox e 645 mil no Chrome.
- **Correção:**
  - Altura virtual limitada, convertendo posição em índice por proporção.
  - Navegação por chave ("ir para 2012"), porque cursor não permite salto arbitrário.

### A17. Avisos (toast) não anunciados e escondidos atrás de modais [A11Y]
- **Local:** l.302, 255-257, 387, 669-670.
- **Problema:**
  - A região live nasce com `display:none`, então muitos leitores de tela não anunciam.
  - Com um `<dialog>` aberto, o toast fica atrás do backdrop.
  - O toast some em 8 s (WCAG 4.1.3 e 2.2.1).
- **Correção:**
  - Contêiner `role="status"` sempre presente; só o texto muda.
  - Região live dentro do modal, ou toast em popover (top layer).
  - Erros e avisos persistentes até serem dispensados.

### A18. Foco encoberto pela barra fixa [A11Y]
- **Local:** `.top` sticky (l.57), toast fixo (l.255), `.side`/`.pv` sticky (l.137, 186).
- **Problema:** o elemento focado pode ficar sob a barra de cerca de 64 px ou sob o toast (WCAG 2.4.11).
- **Correção:** `html{scroll-padding-top:80px;scroll-padding-bottom:80px}` e toast fora da área de foco.

### A19. Bordas de campos com contraste insuficiente [A11Y]
- **Local:** `--line` (l.19), `.i` (l.232), `.tb input`/`select` (l.152), busca do topo (l.58).
- **Problema:** a borda tem cerca de 1,3:1 no tema claro e 1,4:1 no escuro; o mínimo é 3:1 (WCAG 1.4.11).
- **Correção:** variável `--field-border` com pelo menos 3:1 (cerca de #7d8794 no claro e #8a96ab no escuro).

### A20. Input de arquivo sem foco visível [A11Y]
- **Local:** l.527 (input `.sr` com label-botão).
- **Problema:** o foco cai no input invisível, sem anel de foco (WCAG 2.4.7).
- **Correção:** `label:has(input:focus-visible){outline:3px solid var(--focus)}`, ou o input antes do label.

---

## Médio

| # | Local | Problema | Correção | Fonte |
|---|---|---|---|---|
| M1 | l.396, 434, 449, 539, 575 | `innerHTML` com templates e `esc()` manual. `d.id`, `d.cx`, `d.pg`, cores em `style` e o `p` de `ph()` vão sem escape. Hoje são constantes; com dados de OCR, IA e usuários, viram XSS armazenado. | Blade e Vue com escape automático; proibir `{!! !!}` e `v-html`; ESLint `no-unsanitized`; validar ids e cores com allowlist. | SEG, ARQ |
| M2 | l.697-698 | Roteamento `V[h]?h:'painel'`: `#constructor` e `#__proto__` passam, porque são herdados de `Object.prototype`. | `Object.hasOwn(V,h)` ou `Map`; rotas protegidas no servidor. | SEG |
| M3 | l.531-536 | A importação não valida tipo, tamanho nem conteúdo. O CSV com fórmulas gera injeção de planilha ao reexportar. O arquivo é lido inteiro na memória para calcular o hash. | Magic bytes, antivírus, sanitização de PDF, nome UUID; prefixar `= + - @` na exportação; hash incremental em Web Worker. | SEG, PERF |
| M4 | l.382, 596-602, 735 | Acesso externo (TCE/MP): a revogação só remove do array; expiração, marca d'água e registro por página são só texto. | Sessão gov.br com escopo no servidor, URLs pré-assinadas curtas, marca d'água por usuário, log por página. | SEG, REQ |
| M5 | l.558-563, 743 | A medição usa float para dinheiro, e o boletim fixo diverge da tela (ver Inconsistências). O cálculo fica no cliente. | Medição derivada das páginas certificadas, valores em centavos (BIGINT), boletim em PDF/A assinado. | SEG, ARQ, REQ |
| M6 | l.333-342 | Prazos de guarda em texto livre ("Vigência + 10 anos"), que não dão para calcular. | Temporalidade estruturada: anos por fase, evento de início, destinação, ato de aprovação. | ARQ |
| M7 | l.479-480, 721 | Documento aberto numa variável global; `#documento` não tem id. Não dá para compartilhar o link nem recarregar. | Rota `/documentos/{ulid}`. | ARQ |
| M8 | l.505-507, 353, 722 | Dois modelos de caixa física que não conversam. Os documentos de uma caixa são achados por busca textual. | FK `documentos.caixa_id` para a hierarquia depósito > estante > prateleira > caixa. | ARQ |
| M9 | l.376, 663 | O Azure Blob aparece como S3. Ao conectar, o papel de réplica é atribuído automaticamente, sem verificar o WORM no provedor. | Conector próprio; papel escolhido explicitamente; `GetObjectLockConfiguration` no teste. | ARQ |
| M10 | l.381, 680, 690 | O prazo LAI é um contador `d/t`, e o número do menu é fixo em 3. | Datas reais; contadores calculados. | ARQ, REQ |
| M11 | l.383, 500, 618, 345 | "312.480 arquivos" contra 12.480 documentos: a unidade (documento, arquivo ou página) não está definida. | Glossário e campos separados para documento, versão e página. | ARQ |
| M12 | l.540, 676-678 | O material escolhido (dpi e formato) não é gravado no lote. Não há modo de cor nem medição de dpi. | Perfil de captura travado no lote; controle de qualidade automático de dpi no pipeline. | REQ |
| M13 | l.640 | Legado não certificado não é replicado (a regra 2 só replica certificados). São 8.214 PDFs com cópia única. | Replicar tudo o que está no principal. | REQ |
| M14 | ausente | Faltam metadados de preservação (RDC-Arq/OAIS), migração de formato e recolhimento ao arquivo permanente. | Planejar o módulo de preservação. | REQ |
| M15 | l.558-563 | A medição não tem termo de recebimento provisório e definitivo (Lei 14.133 art. 140) nem ligação com a nota fiscal. | Fluxo de recebimento no módulo de contratos. | REQ |
| M16 | l.466, 475, 478, 696 | `exRefresh` recria seis blocos por qualquer mudança. Há 2 a 3 layouts forçados e uma leitura de `scrollTop` sem uso em `keepFocus`. | Atualizar só o que mudou; ler antes de escrever. | PERF |
| M17 | l.275 | `MutationObserver` no documento inteiro dispara `querySelectorAll` em todo frame de rolagem. | Gerar `data-l` no template. | PERF, ARQ |
| M18 | l.565-567 | A busca com IA recria strings por palavra, é sensível a acento e "o mais recente" pega `res[0]`, que é a ordem de geração. | Texto normalizado sem acento, parada em 30, ordenação por data; no servidor, OpenSearch com analisador `brazilian`. | PERF, REQ |
| M19 | l.388-391, 663, 678, 724, 732 | Foco perdido ao fechar modal quando o botão de origem some, e ao desabilitar o botão focado. | Foco de fallback (h1, linha seguinte); `aria-disabled`. | A11Y |
| M20 | l.280-299, 286, 694 | Sem `<header>` e `<footer>`; a busca fica dentro do `<main>`; o menu é `aside` com `h2` antes do `h1`. | Landmarks corretos; menu em `<nav>` com listas. | A11Y |
| M21 | l.728, 730, 679-680 | Revogar chave ou acesso é imediato, sem confirmação, e a resposta LAI é enviada sem revisão (WCAG 3.3.4). | Confirmação com o nome do objeto ou "Desfazer"; etapa de revisão. | A11Y |
| M22 | l.244-246, 21, 147, 101, 200-205, 228, 134, 110, 272, 163-183 | Contrastes não textuais e semântica responsiva: switch desligado com 1,8:1; azul do tema escuro com 1,5:1; caixas físicas só por cor; foco recortado por `overflow`; tabelas empilhadas sem semântica; truncamento com altura fixa. | Ajustar tokens de cor; ícone ou padrão por estado; padding nos contêineres de rolagem; `thead` oculto por clip; `min-height` em rem. | A11Y |

---

## Baixo

| # | Local | Problema | Correção | Fonte |
|---|---|---|---|---|
| B1 | l.676-681, l.~631 | Formulários sem limites: páginas negativas, descrição sem `maxlength`, CNPJ sem validação. | FormRequests com regras. | SEG |
| B2 | l.381, 593 | O texto do pedido LAI ("Prontuário médico de servidor") fica visível a toda a ouvidoria. | Visibilidade por papel; solicitante pseudonimizado. | SEG |
| B3 | l.387, 735 | Toasts com nome de pessoa ou de chave. | Mensagens genéricas; o detalhe vai para a auditoria. | SEG |
| B4 | l.393, 670, 743 | Segredos copiados ficam na área de transferência. | Aviso ao usuário; limpar quando possível. | SEG |
| B5 | l.346, 351 | ID `VSR-XXXX-XXXX` com cerca de 40 bits, semente fixa, sem dígito verificador. | ULID interno e código legível com DV, nunca usado como credencial. | SEG, ARQ |
| B6 | l.678 | ID do lote calculado pelo tamanho do array; pode colidir. | Sequência por órgão. | ARQ |
| B7 | l.567 | O destaque por regex roda sobre HTML já escapado e pode quebrar entidades. | Destaque pelo OpenSearch. | ARQ |
| B8 | l.309 | `fmt` cria um formatador a cada chamada. | `Intl.NumberFormat` reutilizado. | PERF |
| B9 | l.346-355, 485, 592, 607 | Recontagens de `DOCS` a cada render (SEC_STATS e painel). | Contadores calculados uma vez. | PERF |
| B10 | l.712, 467 | A troca entre Lista e Miniaturas remonta a tela e o `ResizeObserver` fica sem `disconnect()`. | Trocar só o conteúdo. | PERF |
| B11 | l.159-163 | Sem `contain` e com posicionamento por `top`. | `contain: strict` e `transform`. | PERF |
| B12 | l.694 | `aria-label` num `span` (contador do menu) é ignorado. | Texto `.sr`. | A11Y |
| B13 | l.419-420, 462, 158 | Árvore sem `aria-expanded`; CSS de `aria-sort` sem uso. | Adicionar ou remover. | A11Y |
| B14 | l.653-682, 626, 593, 116-120 | Asterisco de obrigatório escondido sem legenda; dicas dentro do label; botões repetidos sem contexto; etapas só visuais; placeholder com contraste baixo; tooltips por `title`; inglês sem `lang="en"`; Home/End nas abas. | `aria-describedby`; `aria-label` com o objeto; `aria-current="step"`; `::placeholder{color:var(--mut)}`. | A11Y |

---

## Inconsistências internas do protótipo [REQ, ARQ]

1. **Boletim divergente.** A tela calcula 6.650 − 50 = 6.600 páginas, R$ 2.112,00 (l.558-561). O boletim fixo diz 6.580 páginas e R$ 2.105,60 (l.743) e cita os lotes L-0408 e L-0409, que não existem em `LOTES`.
2. **Lote L-0412.** A auditoria o mostra certificado em 24/11 (l.383), o quadro o mantém em Certificação (l.365) e a medição o conta como certificado no período de 01 a 23/11 (l.558).
3. **Alerta LAI.** O painel aponta o LAI-2026-0091 como o pedido mais antigo, vencendo em 4 dias (l.491, 496), mas o LAI-2026-0089 tem 3 dias restantes (l.381).
4. **Autoridade de sigilo.** O pedido de mudança vai para a "autoridade de sigilo" (l.720), mas nenhum usuário tem esse papel. A matriz dá a permissão só ao Gestor (l.612).
5. **SFTP com documento restrito.** A eliminação de notas de empenho (restritas) cita apagar cópias da "exportação SFTP" (l.554).
6. **Selo com data fixa.** Todo certificado mostra 21/11/2026 14:32, até em documento de 2005.

## O que já está bom

- `esc()` aplicada de forma consistente; sem `eval`, sem `onclick` inline; delegação de eventos com `data-*`.
- Deduplicação de importação com SHA-256 real (`crypto.subtle`).
- Invariante "principal e réplica só com WORM e no Brasil" aplicada no select e na conexão (INV-01); exatamente um principal (INV-02).
- Lista virtual com janela correta, rAF e debounce na busca; ARIA de lista (`aria-setsize`, `aria-posinset`, `aria-activedescendant`).
- `lang="pt-BR"`, skip link, `<dialog>` nativo com Esc e focus trap, abas com setas, `prefers-reduced-motion`, alvos de toque de 24 px ou mais e contraste de texto de 4,5:1 ou mais.
- Diagnóstico de implantação e máquina de etapas do lote coerentes (REQ-CAP-01, REQ-CON-04).

## Decisões em aberto

- **Réplica de dados restritos:** documentos restritos podem ir para a réplica num provedor de terceiro? Recomendação: sim, desde que no Brasil, com WORM e cifrados com chave do órgão.
- **Provedores estrangeiros:** AWS sa-east-1 e Azure Brazil South contam como "dados no Brasil"? Para a ANPD, a questão é onde os dados ficam, mas a empresa controladora é estrangeira. Vale um parecer jurídico.
- **Dados de crianças:** fichas de matrícula (LGPD art. 14) precisam de tratamento especial?
- **Busca:** Meilisearch ou OpenSearch. O architect recomenda **OpenSearch**, pela escala horizontal, agregações para facetas, destaque por página, analisador `brazilian` e filtro de acesso complexo.
- **Normas a incluir no `CLAUDE.md`:** Res. CONARQ 40/2014 (eliminação) e Dec. 7.724/2012 (regulamento da LAI).

## Arquitetura-alvo resumida (architect)

- **Telas e módulos:** Laravel em monólito modular (`app/Domain/<Contexto>`). Inertia com Vue 3 nas telas internas; Blade puro no portal, na verificação e na área do auditor externo.
- **Bibliotecas:** spatie/laravel-permission (teams = órgão), spatie/laravel-model-states e Horizon.
- **Pipeline:**
  - etapas: staging (checksum e antivírus), controle de qualidade de dpi, OCR (OCRmyPDF `pdfa-2`; plantas e fotos em PNG), veraPDF, IA, conferência humana, XMP, hash, assinatura (PAdES; CAdES destacada para PNG), WORM, réplica, índice e publicação;
  - o Laravel orquestra (máquina de estados no banco, transactional outbox) e o Python só executa;
  - contrato JSON versionado sobre RabbitMQ ou Redis Streams;
  - idempotência por `sha256(órgão|doc|etapa|entrada|params)`.
- **Assinatura:** serviço isolado com pyHanko e PKCS#11; o PHP nunca toca a chave. Validar no ITI antes de fixar a biblioteca; a alternativa é o Demoiselle Signer.
- **Buckets (todos no Brasil):** `acv-staging`, `acv-preservacao` (principal), `acv-preservacao-replica` (outro provedor, outra equipe), `acv-publico` (única fonte da exportação) e `acv-auditoria`.
- **Chaves de objeto e criptografia:** `org/{orgao}/doc/{ano}/{ulid}/v{n}/{tipo}-{sha256[0:16]}.{ext}`, sem PII. Chave KMS por órgão e chave de dados por documento.
- **Escala (ordem de grandeza, a validar):**
  - armazenamento: 10 milhões de páginas a cerca de 150 KB dão 1,5 TB por cópia, uns R$ 400 a 1.000 por mês com 3 cópias;
  - OCR: barato e horizontal;
  - gargalo: humano (captura e conferência) e carimbo do tempo (custo por carimbo, recarimbo LTA; mitigar com carimbo sobre raiz Merkle, RFC 4998);
  - OpenSearch com índices `documentos`, `paginas` e `publico`, routing por órgão e `search_after` com PIT.

---

## Plano da v3

### Fase intermediária v2.2 (2 a 3 semanas, em paralelo à F0)

A v2.2 serve só para validar o modelo de negócio e o modelo legal com as prefeituras, **sem tentar resolver segurança no cliente**, o que daria uma falsa sensação de proteção. Ela corrige no protótipo:

- **Modelo legal:**
  - retenção vinda da temporalidade;
  - sigilosos com principal e réplica;
  - graus LAI com TCI, separados da informação pessoal;
  - 13 metadados com hash e data da digitalização por documento;
  - exportação só de público com tarja aprovada;
  - LAI com recurso e fundamento;
  - estados separados.
- **Inconsistências internas:** as 6 listadas acima.
- **Acessibilidade básica:** C11, A17, A18 e A19.
- **Infraestrutura da página:** fontes locais.
- **Novas telas:** telas simuladas das três prioridades.
- **Aviso:** faixa fixa "Dados fictícios – sem controles de segurança".

**Por quê:** essas regras definem as chaves do banco e a retenção no S3, e o object lock em modo compliance é irreversível. Validar antes evita retrabalho.

### Ordem de prioridade

1. Isolamento entre órgãos e controle de acesso no servidor. Sem isso, qualquer outra função vaza dados.
2. Modelo legal: temporalidade, graus LAI e metadados. Ele define o esquema e a retenção.
3. Integridade, preservação e legal hold. O hold precisa existir antes de qualquer eliminação.
4. Assinatura e autenticidade.
5. Busca, LAI, exportação e integrações.
6. Dossiês, que dependem do item 1 e da busca.
7. Assistente de IA, que depende de tudo o que vem antes.

**Acessibilidade** não é uma fase: cada fase entrega suas telas em conformidade com WCAG 2.2 AA e eMAG, e a F8 só faz a auditoria final.

### Fases

| Fase | Duração | Entregas principais | Depende de | Critério de saída |
|---|---|---|---|---|
| **F0 – Fundação** | 3 sem. | ADRs: multi-tenant (`orgao_id` + global scope), OpenSearch, provedor de IA no Brasil, HSM/KMS, duas regiões no Brasil. Modelo de ameaças, RIPD, parecer jurídico (LAI, LGPD, retenção), CI com SAST e testes. | — | ADRs aprovados; staging pronto |
| **F1 – Núcleo seguro** | 6 sem. | MFA (TOTP/WebAuthn/gov.br) e step-up real (C7). Policies com RBAC + atributos (grau, PII, unidade) e segregação de funções (C1, A11). `orgao_id` em tudo, com teste de vazamento (C9). API com cursor (C10). Auditoria append-only encadeada (C8). CSP, fontes locais, segredos no servidor (A2, A5). Explorador acessível (C11, A14, A17-A20). | F0 | Pentest interno sem crítico ou alto em autorização; `/documentos/{id}` sem permissão devolve 404 e fica auditado |
| **F2 – Modelo arquivístico e legal** | 5 sem. | Temporalidade estruturada (M6), graus LAI com TCI e informação pessoal separada (C6), estados separados (A7), 13 metadados (C5), IDs com DV (B5), modelo de caixa único (M8), valores em centavos (M5). | F1 | Metadados validados contra o Dec. 10.278; tabela de temporalidade do município importada |
| **F3 – Ingestão, preservação e legal hold** | 7 sem. | Workers OCRmyPDF e veraPDF, com camada de texto (PDF/A-2u na preservação; PDF/A-2a ou PDF/UA na versão pública) (C12). SHA-256 e deduplicação por órgão. Object lock com retenção calculada no principal e na réplica, sigilosos incluídos (C3, C4), com criptografia envelope KMS. Migração de destino (A8). **Legal hold completo.** | F2 | Reconciliação banco × principal × réplica sem divergência em 100 mil objetos; testes de hold passando |
| **F4 – Assinatura e autenticidade** | 4 sem. | Serviço isolado com HSM/KMS, PAdES ICP-Brasil e carimbo do tempo. Certificado vencido ou revogado bloqueia (A10). Manifesto de hashes do lote amarrado à aprovação. `/verificar` não enumerável (A6). | F3 | Assinaturas validadas no verificador do ITI; teste de oracle sem revelar nada |
| **F5 – Busca, LAI, exportação, integrações** | 6 sem. | OpenSearch com filtro de órgão e permissão na consulta. CPF com finalidade e registro (A3). LAI com datas, recursos e fundamento (A9). Exportação só de `acv-publico` (C2). Webhooks e conectores anti-SSRF (A1). | F1–F4 | Suíte de vazamento (busca, exportação, IA) zerada; testes de SSRF bloqueados |
| **F6 – Dossiês** | 5 sem. | Prioridade 1 (abaixo). | F5 | Critérios de aceite da P1 |
| **F7 – Assistente de IA** | 6 sem. | Prioridade 3 (abaixo). | F5, F6 | Critérios de aceite da P3 |
| **F8 – Endurecimento e piloto** | 5 sem. | Pentest externo, auditoria final WCAG 2.2 AA e eMAG, carga de 1 milhão de documentos por órgão, piloto com 1 ou 2 prefeituras. | F1–F7 | Aceite formal do piloto |

**Prazo estimado:** cerca de 47 semanas, com a v2.2 em paralelo à F0.

### Prioridade 1: dossiês por relação (fornecedor, servidor, imóvel)

- **Desenho funcional:**
  - Página da entidade: cabeçalho (tipo, chave, nome), linha do tempo dos documentos e filtros.
  - Fila de vínculos sugeridos pela IA, com a evidência (página e trecho).
  - O usuário confirma ou rejeita cada vínculo.
- **Modelo mínimo:**
  - `entidades`: `id`, `orgao_id`, `tipo` (fornecedor, servidor ou imóvel), `chave_normalizada` (CNPJ, matrícula ou inscrição imobiliária), `cpf_hmac`, `cpf_cifrado`, `nome`.
  - `documento_entidade`: `documento_id`, `entidade_id`, `papel` (contratado, interessado, proprietário…), `origem` (IA, manual ou integração), `confianca`, `status` (proposto, confirmado ou rejeitado), `evidencia`, `decidido_por`, `decidido_em`.
- **Regras:**
  - Cada documento do dossiê passa pela mesma policy do documento isolado.
  - O dossiê **não mostra contagem de itens ocultos**, para não virar oracle.
  - O dossiê de servidor é dado pessoal: perfil restrito (RH ou controle interno), finalidade obrigatória e acesso registrado.
  - CPF nunca em texto claro no índice.
  - A IA só propõe; nenhum vínculo vale sem confirmação humana.
  - CNPJ e CPF passam pela validação do dígito verificador.
- **Aceite:**
  - Um usuário sem acesso a sigiloso não encontra nenhum indício do documento, nem na API nem na contagem.
  - Toda confirmação, rejeição ou desvínculo fica auditada.
  - Uma chave inválida é rejeitada.
  - Um dossiê com 5 mil documentos abre em menos de 2 s, com paginação.

### Prioridade 2: congelamento por processo (legal hold)

- **Desenho funcional:**
  - Cadastro do processo (judicial, TCE, MP, pedido LAI ou sindicância) com número, fundamento e ato de instauração anexado.
  - Escopo: documentos avulsos, um dossiê inteiro, uma série ou um período. Um critério também alcança os documentos que entrarem depois.
  - Painel com o status da aplicação no principal e na réplica.
- **Modelo mínimo:**
  - `legal_holds`: `id`, `orgao_id`, `tipo`, `numero_processo`, `fundamento`, `ato_instauracao_id`, `status`, `criado_por`, `liberado_por`, `ato_liberacao_id`, `liberado_em`.
  - `legal_hold_itens`: `hold_id`, `documento_id`, `criterio`, `aplicado_em`, `s3_principal_ok`, `s3_replica_ok`.
- **Regras:**
  - O hold se sobrepõe à temporalidade.
  - No banco, triggers e policies bloqueiam eliminação, alteração de conteúdo ou de metadados críticos, reclassificação e expiração de retenção. A tentativa recebe HTTP 423 e fica auditada.
  - No S3, `LegalHold=ON` vale para **todas as versões**, no principal e na réplica, aplicado por um serviço com credencial própria. A credencial da aplicação não remove hold nem faz bypass de governance.
  - Com vários holds no mesmo documento, o S3 só é liberado quando não sobrar nenhum ativo.
  - A liberação exige ato formal anexado, aprovação de autoridade diferente de quem criou e step-up.
  - Uma reconciliação diária entre banco e buckets gera alerta em caso de divergência.
  - A lista de eliminação (A12) recusa documento com hold.
- **Aceite:**
  - Eliminar, alterar ou deixar expirar um documento com hold falha no banco e nos dois buckets, mesmo pela API S3 direta.
  - Liberar sem ato ou sem segundo aprovador falha.
  - Uma divergência simulada é detectada em até 24 h.
  - A trilha completa do hold pode ser exportada.

### Prioridade 3: assistente de IA com execução só após aprovação humana

- **Desenho funcional:**
  - O usuário pede uma tarefa (classificar, vincular a dossiê, montar pacote de auditoria, rascunhar resposta LAI).
  - A IA devolve uma **proposta**, não uma ação. A proposta mostra prévia, diff (antes e depois), as fontes usadas e o nível de sensibilidade.
  - Botões: aprovar, editar ou rejeitar.
- **Modelo mínimo:**
  - `propostas_ia`: `id`, `orgao_id`, `solicitante_id`, `tipo_acao`, `entrada`, `contexto_doc_ids`, `payload`, `payload_hash`, `diff`, `modelo`, `versao_modelo`, `sensivel`, `status` (pendente, aprovada, rejeitada, executada, falhou ou expirada), `aprovador_id`, `step_up_em`, `executada_em`.
- **Regras:**
  - O contexto é montado no servidor com os filtros de permissão do solicitante; o modelo nunca recebe o que o usuário não pode ver.
  - A IA não executa nada. Um **executor determinístico** refaz a checagem de permissão do aprovador no momento da execução e só executa se o `payload_hash` for igual ao aprovado.
  - Ações sensíveis (sigiloso, PII, exportação, resposta LAI, vínculo de servidor) exigem step-up.
  - A resposta LAI exige ainda aprovador diferente do proponente e nunca é enviada automaticamente.
  - O texto vindo de documento ou OCR é tratado como dado, não como instrução: ferramentas em allowlist e modelo sem saída de rede, para proteger contra prompt injection.
  - O modelo roda em infraestrutura no Brasil, com contrato de tratamento de dados (DPA), sem retenção e sem uso para treino.
  - Há um interruptor para desligar a IA por órgão.
  - Tudo vai para a auditoria, com modelo e versão.
- **Aceite:**
  - Um teste com usuário sem acesso a sigilosos confirma, pelo log de contexto, que nenhum trecho sigiloso chegou ao modelo.
  - Um payload alterado depois da aprovação não é executado.
  - Uma injeção plantada no OCR não gera ação.
  - 100% das propostas e execuções ficam auditadas.

### Riscos e mitigação

| Risco | Mitigação |
|---|---|
| Object lock em modo compliance é irreversível | Testar em governance no staging; ativar compliance só depois de validar a retenção (F3) |
| Não haver IA hospedada no Brasil com qualidade suficiente | Avaliar na F0 um provedor com região BR ou modelo aberto em infraestrutura própria; a F7 pode atrasar sem bloquear o resto |
| Vazamento entre órgãos | Global scope obrigatório, testes automáticos, revisão de toda consulta "raw" |
| Interpretação de LAI e LGPD | Parecer jurídico na F0; validação com o arquivo municipal na v2.2 |
| Custo de HSM e de duas regiões | KMS gerenciado no Brasil; infraestrutura compartilhada com isolamento lógico e criptográfico |
| Custo e latência do carimbo do tempo em escala | Negociar volume com a ACT; carimbo sobre raiz Merkle (RFC 4998) |
| Desempenho do filtro de permissão no OpenSearch | Carga de 1 milhão de documentos já na F5 |
| O protótipo ser confundido com o produto | Faixa de aviso; nenhum dado real |

### Fora da v3

- App móvel e captura em campo.
- Integração com SEI, e-SIC federal e sistemas legados (na v3, só importação por CSV).
- Certificação RDC-Arq e integração com AtoM/Archivematica (a v3 só prepara o terreno).
- Conectores além de Google Drive, OneDrive e SFTP.
- IA que execute sem aprovação ou que envie dados para fora.
- Assinatura de cidadãos no portal.
- BI avançado e multi-idioma.
