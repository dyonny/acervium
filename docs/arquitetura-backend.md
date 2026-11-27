# Backend do modelo vendável (Fase 3)

Este documento resume o que o backend Laravel e o worker de OCR fazem hoje, como rodar e testar, e o que ficou para a próxima rodada.

- **Especificação:** [`ESPECIFICACAO.md`](ESPECIFICACAO.md).
- **Lacunas iniciais:** [`analise-lacunas.md`](analise-lacunas.md).

## Módulos

| Módulo | O que faz | Onde |
|---|---|---|
| 1. Modelo de dados (seção 4) | Classes (plano de classificação e temporalidade), dossiês, volumes com os 13 metadados do Decreto, peças, páginas (folha, lado, verso em branco, perfil do Anexo I), juntadas, versões de metadado, caixas, lotes, movimentações, empréstimos. Todas as migrações são reversíveis, e as tabelas antigas continuam existindo. | `database/migrations/2026_11_26_*`, `app/Models` |
| 2. Configuração por órgão (seção 3) | `organization_model` (pastas, metadados ou híbrido, padrão híbrido), ordem das pastas, modo de separação, limite de confiança, módulos de IA (desligados) e lista "nunca sai". A navegação do acervo é montada pelo modelo. | `ConfiguracaoOrgao`, `Api\ConfiguracaoController`, `Servicos\NavegacaoAcervo` |
| 3. OCR (seção 8) | O Laravel publica pedidos no Redis. O worker Python roda OCRmyPDF + Tesseract e devolve o texto por página. O comando `acervium:ocr-resultados` grava o texto. Também há QR assinado com HMAC. | `Servicos\Ocr`, `worker/ocr`, `Support\QrAssinado` |
| 4. Certificação (seções 7 e 10) | Bloqueio por contagem de folhas, metadado vazio barrado, hash SHA-256, assinatura e carimbo de teste, volume imutável, correção como nova versão, juntada, bloqueio de descarte. | `Servicos\Certificacao`, `Servicos\Eliminacao` |
| 5. Permissão e API (seções 10 e 11) | `DossiePolicy`, dossiês com 404 igual para quem não pode ver, busca por folha com a permissão antes da busca, ações só para gestora e admin, auditoria. | `Policies`, `Busca`, `Api\DossieController`, `Api\VolumeController` |

### Seções 12 e 13 (cuidados comerciais e backlog)

Todas as tabelas são novas (migração `2026_11_26_000005`), e nada antigo é apagado. A gestão do contrato vale só para gestora e admin do órgão inteiro, ou seja, sem secretaria definida, porque cruza todas as secretarias.

| Item | O que faz | Onde |
|---|---|---|
| 12. Exportação BagIt | Pacote BagIt 1.0 (RFC 8493): PDF/A de cada volume, metadados em JSON e XML, `manifest-sha256.txt`, `tagmanifest-sha256.txt` e `bag-info.txt` com `Payload-Oxum`. O pacote fica no próprio servidor. | `Servicos\Exportacao\PacoteBagit`, `POST /api/gestao/exportacoes` |
| 12. Boletim de medição mensal | Conta as páginas certificadas no mês (imagens; verso em branco não conta), por lote, secretaria e modo de separação, com o hash de cada volume. Sai em JSON ou CSV. | `Servicos\Gestao\BoletimMedicao`, `GET /api/gestao/medicao?competencia=AAAA-MM` |
| 12. Sigilosos e saúde não saem | Ponto único que responde "pode ir a serviço externo?". As regras fixas são sigiloso e saúde; o órgão pode acrescentar restrito e pessoal. | `Support\Soberania` |
| 12. Devolução do acervo | Pacote com finalidade de devolução e relatório assinado. O relatório é montado a partir do próprio pacote, gravado uma vez e registrado na auditoria. | `PacoteBagit::relatorioDevolucao` |
| 13.1 Contagem de folhas | Já existia: bloqueia a certificação. | `ServicoCertificacao` |
| 13.2 Controle de imagem | O worker mede dpi, inclinação, tinta, tamanho e dHash. O servidor aplica o Anexo I: abaixo de 300 dpi (600 para plantas) ou mais de 5° reprova; acima de 2°, folha quase em branco ou imagem cortada geram alerta. Página reprovada impede a conferência. | `worker/ocr/acervium_ocr/imagem.py`, `Servicos\Captura\ControleImagem` |
| 13.3 Conferência por amostragem | Plano de aceitação zero pela distribuição hipergeométrica (padrão: 95% de confiança, 2% tolerado). Sorteio reprodutível pela semente gravada. Um erro manda o lote para a conferência integral. Só entra lote sem página de baixa confiança nem reprovada. | `Servicos\Captura\ConferenciaAmostral` |
| 13.4 Produtividade | Por operador e por estação: lotes, páginas, horas, páginas por hora e volumes certificados. | `Servicos\Gestao\Produtividade` |
| 13.5 Duplicatas | Por imagem (dHash com faixas de 16 bits e Hamming até 3) e por texto normalizado. Ignora grupos grandes (formulário padrão, página em branco). Só aponta: não apaga nada. | `Servicos\Gestao\Duplicatas` |
| 13.6 e 13.7 Original e empréstimo | Endereço da caixa (depósito, estante, prateleira, posição). Empréstimo e devolução com movimentação da caixa e auditoria. | `Servicos\Custodia\Custodia` |
| 13.8 Congelamento | Legal hold com motivo e referência. A liberação fica no histórico. Bloqueia a eliminação e o alerta de guarda. | `Servicos\Custodia\LegalHold` |
| 13.9 Dossiês por relação | Fornecedor, servidor ou imóvel. O identificador é normalizado, e a permissão é aplicada antes da consulta. | `DossieRelacao`, `GET /api/relacoes` |
| 13.10 Portal LAI | Pedido com 20 dias, prorrogável uma vez por mais 10, e negativa fundamentada. Tarja automática (CPF, RG, e-mail, telefone, cartão do SUS, CID) que falha fechada. Revisão humana antes de publicar. Portal público `/transparencia` só com processo público e sem dado de saúde; a retirada do portal não apaga. | `Servicos\Lai`, `PortalLaiController` |
| 13.11 Alertas | Guarda vencida ou a vencer em 90 dias, pedido LAI a 5 dias ou vencido, original não devolvido. Comando `acervium:alertas`, todo dia às 6h. O alerta resolvido é marcado, não apagado. | `Servicos\Gestao\Alertas` |
| 13.12 Estação sem internet | Diário SQLite local e envio com HMAC quando a rede volta, idempotente por `id_local`. O servidor confere a assinatura, a janela de 10 minutos, o SHA-256 e o tipo real do arquivo. | `worker/estacao`, `Servicos\Estacao\ReceberDaEstacao`, `acervium:estacao-criar` |
| 13.13 Celular lê o QR da caixa | Página `/campo` (câmera com `BarcodeDetector` ou código digitado). A API confere a assinatura do QR e registra a movimentação. | `campo.blade.php`, `public/js/campo.js`, `GET /api/caixas/qr` |
| 13.14 Assistente de IA | Desligado por padrão. Ligado, recebe só metadados de dossiês que podem sair e propõe ações de uma lista fechada (congelar, liberar, incluir na listagem da CPAD). Nada roda sem aprovação de gestora ou admin. | `Servicos\Assistente` |

### Multi-órgão e painel da plataforma

Cada órgão é um cliente. Cada cliente só vê o que é dele: documentos antigos, dossiês, busca, usuários, configuração e auditoria. Não existe mais "primeiro órgão" como padrão. A regra fica em `App\Support\OrgaoAtual` e no middleware `orgao`.

| Item | O que faz | Onde |
|---|---|---|
| Equipe da plataforma | Perfil `plataforma`, sem órgão. Entra com senha e código do aplicativo autenticador (TOTP, RFC 6238), e cada código vale uma vez. Não acessa as telas dos clientes nem o conteúdo dos documentos. | `AuthController::confirmarCodigo`, `App\Support\Totp`, `acervium:plataforma-usuario` |
| Painel `/plataforma` | Lista de clientes com alertas. A ficha de cada cliente tem as abas Cadastro (com contatos), Contrato e plano (com aditivos), Módulos, Implantação (8 etapas e documentos), Preservação digital, Uso e Encerramento. | `PlataformaController`, `Servicos\Plataforma\*`, views `plataforma/*` |
| Planos e módulos | Planos Essencial, Profissional e Completo. O módulo vem do plano do contrato vigente e pode ser ligado ou desligado só para um cliente. Módulo desligado some do menu e é bloqueado no servidor (`modulo:portal_lai`, `estacao`, `campo`, `exportacao`). A IA só liga se o plano incluir. | `App\Support\Modulos`, `ExigeModulo` |
| Preservação digital | O espaço usado é medido pelo sistema todo dia, com crescimento por mês e a data em que acaba. A integridade de cada PDF/A é verificada toda semana pelo SHA-256. Os locais de armazenamento (principal, réplica e cópia fria) são cadastrados sem credenciais. | `Preservacao`, `acervium:medir-armazenamento`, `acervium:verificar-integridade` |
| Alertas da plataforma | Contrato a vencer em 90 dias, armazenamento acima de 80% ou 90%, franquia de páginas ou de usuários ultrapassada, integridade com falha, local fora do ar, falta de réplica, estação sem contato, etapa da implantação atrasada e prazo de eliminação depois da devolução. Franquia passada avisa, mas não bloqueia. | `PainelPlataforma::resumo` |
| Encerramento | A devolução só é registrada se já houver pacote de devolução. Ela define o prazo de 90 dias para eliminar os dados (contrato de operador, LGPD). Nada é apagado automaticamente. | `Clientes::registrarDevolucao` |
| Meu contrato | O admin do cliente vê plano, vigência, franquias, uso, módulos, preservação e implantação, só para leitura. | `/meu-contrato` |
| Auditoria | Toda mudança feita pela plataforma vai para a trilha do próprio cliente, e cada registro guarda o órgão. | `Auditoria::registrar(..., orgaoId:)` |

**Ainda não feito:**
- Subdomínio por cliente: o campo existe, mas o acesso ainda é pelo mesmo endereço.
- Acesso de suporte autorizado pelo cliente.
- Perfis diferentes dentro da equipe, como comercial e técnico.
- Faturamento.

## Rotas novas (sessão autenticada, prefixo `/api`)

| Método | Caminho | Quem |
|---|---|---|
| GET / PUT | `/configuracao/organizacao` | todos leem; gestora e admin alteram |
| GET | `/acervo/navegacao` | todos (filtrado pela permissão) |
| GET | `/dossies`, `/dossies/{codigo}` | todos (filtrado; 404 igual para quem não pode ver) |
| GET | `/busca/folhas?q=&secretaria=&ano=` | todos (permissão antes da busca) |
| POST | `/dossies/{codigo}/volumes/{n}/justificativa` | gestora e admin |
| POST | `/dossies/{codigo}/volumes/{n}/certificar` | gestora e admin |
| POST | `/dossies/{codigo}/volumes/{n}/metadados` | gestora e admin |
| POST | `/dossies/{codigo}/juntadas` | gestora e admin |
| GET | `/gestao/medicao`, `/gestao/produtividade`, `/gestao/duplicatas`, `/gestao/exportacoes` | gestora e admin do órgão inteiro |
| POST | `/gestao/exportacoes`, `/gestao/exportacoes/{id}/relatorio-devolucao`, `/gestao/alertas/gerar` | gestora e admin do órgão inteiro |
| GET | `/gestao/alertas` | gestora e admin, mais ouvidoria (LAI) e comissão (guarda) |
| POST | `/dossies/{codigo}/volumes/{n}/controle-imagem`, `/lotes/{codigo}/amostragem`, `/amostragens/{id}/decisao` | gestora e admin |
| GET | `/dossies/{codigo}/original` | quem vê o dossiê (quem retirou e o histórico só para gestora, admin e operador) |
| POST | `/dossies/{codigo}/emprestimos`, `/devolucao`, `/congelamento`, `/congelamento/liberar` | gestora e admin |
| GET | `/relacoes?tipo=&identificador=` | gestora, admin, comissão e consulta (filtrado) |
| GET / POST | `/caixas/qr?token=`, `/caixas/{codigo}/movimentacoes` | gestora, admin e operador |
| GET / POST | `/lai/pedidos`, `/lai/pedidos/{protocolo}/prorrogacao`, `/resposta`, `/dossies/{codigo}/volumes/{n}/tarja` | ouvidoria, gestora e admin |
| POST | `/lai/versoes/{id}/publicacao`, `/lai/versoes/{id}/retirada` | gestora e admin |
| GET / POST | `/assistente/propostas`, `/assistente/propostas/{id}/decisao` | gestora e admin |
| POST | `/api/estacao/recebimentos` (sem sessão nem CSRF; assinatura HMAC da estação) | estação cadastrada |
| GET | `/transparencia`, `/transparencia/{id}` (público, sem login) | qualquer pessoa |

## Como testar

```sh
cd backend && php artisan test                                   # PHPUnit (173 testes)
cd worker/ocr && python -m unittest discover -s tests -t .        # worker de OCR (o teste com OCRmyPDF real é pulado sem ele)
cd worker/estacao && python -m unittest discover -s tests -t .    # estação sem internet
cd e2e && E2E_SENHA=... E2E_QR_CHAVE=... npx playwright test      # 56 testes (precisa do servidor, do acervo de demonstração e de e2e/preparar-usuarios.sh)
```

Os testes das seções 12 e 13 ficam em `CapturaGestaoTest`, `GestaoContratoTest`, `CustodiaTest`, `LaiTest`, `AssistenteTest` e `EstacaoTest`. A assinatura da estação usa o mesmo vetor no PHP e no Python.

Os testes PHP que exigem a Fase 3 são estes:

| Teste exigido | Arquivo |
|---|---|
| Modelo de organização | `OrganizacaoAcervoTest` |
| Bloqueio por contagem de folhas | `CertificacaoTest` |
| Imutabilidade do volume certificado | `CertificacaoTest` |
| Permissão antes da busca | `PermissaoBuscaTest` |
| Bloqueio de descarte de permanentes | `CertificacaoTest` |
| Migrações reversíveis | `MigracoesReversiveisTest` |

## Segredos

A chave do QR, o certificado e a senha vêm só do `.env`: `ACERVIUM_QR_CHAVE` e `ACERVIUM_CERT_*`. Nada disso vai para o repositório. O `.env.example` traz as variáveis vazias.

O segredo de cada estação de escaneamento é criado por `php artisan acervium:estacao-criar` e aparece uma única vez. No banco, ele fica cifrado com a `APP_KEY`; na estação, fica só no ambiente (`ACERVIUM_ESTACAO_CHAVE`).

O upload da estação chega ao PHP antes de a assinatura ser conferida. Por isso o tamanho deve ser limitado também no proxy (`client_max_body_size`) e no PHP (`upload_max_filesize`, `post_max_size`).

## O que ficou para a próxima rodada

| Item | Situação |
|---|---|
| Laravel Horizon | A fila de OCR usa listas do Redis com um comando agendado. O Horizon exige `ext-pcntl` (Linux) e entra no servidor de produção. |
| OpenSearch via Scout | A busca está atrás da interface `BuscaFolhas`. A implementação de banco (`LIKE`) não tolera acento nem erro de OCR; o driver OpenSearch com analisador pt-BR é o próximo passo. |
| S3 com object lock | O hash é lido do disco configurado (`ACERVIUM_DISCO_ACERVO`). Gravar com retenção pelo prazo da classe depende do bucket brasileiro com object lock e do pacote `league/flysystem-aws-s3-v3`. |
| PAdES ICP-Brasil e carimbo real | Só existe o assinador de teste (RSA destacada, não é PAdES). O provedor real entra atrás da interface `Assinador` (fora do escopo, seção 15). |
| MariaDB | Os testes rodam em SQLite. As migrações usam só tipos portáveis, mas falta rodá-las uma vez em MariaDB. |
| Protótipo ligado à API | O protótipo continua com dados simulados no navegador. Trocar o `SERVIDOR` simulado pelas rotas acima é a próxima etapa. |
| Estação: medidas de imagem automáticas | O arquivo que chega da estação já é ligado ao volume em Gestão › Arquivos das estações (`POST /api/estacao/recebimentos/{id}/vinculo`), sem sobrescrever nada e conferindo o lote, e o OCR é pedido na hora. Falta o worker enviar sozinho as medidas de `imagem.py` para `/controle-imagem`. O worker de OCR precisa de `ACERVIUM_OCR_RAIZ_ENTRADA` apontando para `storage/app`. |
| Telas das seções 12 e 13 | Já existem `/gestao` (alertas, medição, produtividade, duplicatas e exportação), `/lai` (pedidos), `/campo` e o portal `/transparencia`. Ainda sem tela: custódia do original, congelamento, tarja e publicação, amostragem e assistente, que por enquanto funcionam só pela API. |
| Tarja | A tarja automática não reconhece nomes, endereços nem datas de nascimento. A revisão humana antes de publicar continua obrigatória. |
| Escala | O BagIt, as duplicatas e os alertas rodam na requisição ou no comando. Com acervo grande, devem ir para fila (job), e as duplicatas devem ler em blocos. |
