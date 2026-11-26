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

## Como testar

```sh
cd backend && php artisan test                    # PHPUnit (126 testes)
cd worker/ocr && python -m unittest -v             # worker (o teste com OCRmyPDF real é pulado sem ele)
cd e2e && E2E_SENHA=... npx playwright test        # protótipo e telas (precisa do servidor e de e2e/preparar-usuarios.sh)
```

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

## O que ficou para a próxima rodada

| Item | Situação |
|---|---|
| Laravel Horizon | A fila de OCR usa listas do Redis com um comando agendado. O Horizon exige `ext-pcntl` (Linux) e entra no servidor de produção. |
| OpenSearch via Scout | A busca está atrás da interface `BuscaFolhas`. A implementação de banco (`LIKE`) não tolera acento nem erro de OCR; o driver OpenSearch com analisador pt-BR é o próximo passo. |
| S3 com object lock | O hash é lido do disco configurado (`ACERVIUM_DISCO_ACERVO`). Gravar com retenção pelo prazo da classe depende do bucket brasileiro com object lock e do pacote `league/flysystem-aws-s3-v3`. |
| PAdES ICP-Brasil e carimbo real | Só existe o assinador de teste (RSA destacada, não é PAdES). O provedor real entra atrás da interface `Assinador` (fora do escopo, seção 15). |
| MariaDB | Os testes rodam em SQLite. As migrações usam só tipos portáveis, mas falta rodá-las uma vez em MariaDB. |
| Protótipo ligado à API | O protótipo continua com dados simulados no navegador. Trocar o `SERVIDOR` simulado pelas rotas acima é a próxima etapa. |
| Estação de captura offline e leitura de QR na imagem | O worker já verifica o QR (`qr.ler_imagem`, com pyzbar). A estação com fila local e reenvio ainda não existe. |
