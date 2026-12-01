# Estação de escaneamento do Acervium

Serve para as estações sem internet estável, como a da Saúde (especificação, seção 13, item 12).

O scanner grava na pasta monitorada, e a estação registra cada arquivo num diário local (SQLite), com o SHA-256. Quando a rede volta, ela envia tudo ao servidor. Usa só a biblioteca padrão do Python (3.11 ou mais novo).

## Como funciona

1. **Varredura.** A cada ciclo, os PDF e TIFF novos da pasta entram no diário como pendentes. Arquivo terminado em `.parte` (ainda sendo gravado) é ignorado. O mesmo conteúdo com outro nome não entra duas vezes.
2. **Sincronização.** Cada pendente é enviado em `POST /api/estacao/recebimentos`, com o arquivo e os campos assinados com HMAC-SHA256 pelo segredo da estação.
3. **Sem rede ou servidor fora do ar.** O arquivo continua pendente e o ciclo para. Na volta da rede, o envio recomeça de onde parou.
4. **Recusa do servidor.** Se a assinatura ou o conteúdo não conferem, o arquivo fica como `recusado` no diário para alguém conferir. Reenviar igual não adiantaria.
5. **Confirmação.** O arquivo só é marcado como enviado depois que o servidor confirma o mesmo SHA-256. Nada é apagado da pasta do scanner.

O servidor confere:
- a assinatura;
- a janela de 10 minutos do campo `momento`, contra reenvio de mensagem antiga;
- o tamanho e o SHA-256 do arquivo.

O reenvio do mesmo `id_local` não duplica nada (veja `App\Servicos\Estacao\ReceberDaEstacao`).

## Instalação

No servidor, cadastre a estação. O segredo aparece uma única vez:

```sh
php artisan acervium:estacao-criar EST-SAUDE-01 "Estação da Saúde"
```

Na estação, configure as variáveis de ambiente. Elas nunca vão para o Git:

| Variável | Uso |
|---|---|
| `ACERVIUM_ESTACAO_URL` | Endereço do servidor, sempre com HTTPS |
| `ACERVIUM_ESTACAO_CODIGO` | Código da estação |
| `ACERVIUM_ESTACAO_CHAVE` | Segredo mostrado pelo comando acima |
| `ACERVIUM_ESTACAO_PASTA` | Pasta onde o scanner grava |
| `ACERVIUM_ESTACAO_DIARIO` | Arquivo do diário (padrão: `diario-estacao.sqlite`) |
| `ACERVIUM_ESTACAO_LOTE` | Lote em captura (opcional) |
| `ACERVIUM_ESTACAO_CICLO` | Segundos entre ciclos (padrão: 30) |

Para iniciar:

```sh
python -m acervium_estacao
```

## Testes

```sh
python -m unittest discover -s tests -t .
```

O teste de assinatura usa o mesmo vetor de `backend/tests/Feature/EstacaoTest.php`. O teste de envio sobe um servidor HTTP local, que confere o multipart e a assinatura.
