# Como contribuir

Obrigado pelo interesse no Acervium. O projeto é documentado e discutido em português.

## Issues

- Antes de abrir, procure se já existe uma issue parecida.
- Para defeito: o que aconteceu, o que era esperado e os passos para reproduzir.
- Para sugestão: o problema que ela resolve e, se puder, a parte da [especificação](docs/ESPECIFICACAO.md) que ela toca.
- **Vulnerabilidade não vai em issue.** Siga o [`SECURITY.md`](SECURITY.md).
- Nunca cole dados reais de pessoas ou de prefeituras. Use dados fictícios.

## Branch e commit

- Crie o branch a partir do `master`, com o formato `tipo/descricao-curta`, sem acento e sem espaço. Exemplos: `ajuste/menu-usuario-cortado`, `site/estatisticas-cloudflare`, `docs/publicacao`.
- Mensagem de commit em português, no imperativo ou descrevendo o resultado, curta na primeira linha. Um commit por etapa.
- Não commite `.env`, certificados, senhas nem chaves. Segredos ficam só no `.env`.
- Migração de banco precisa ser reversível (`down` funcionando), e nada é apagado sem combinar antes.

## Antes do pull request

Rode os testes e confira que passam:

```sh
cd backend && php artisan test
cd worker/ocr && python -m unittest discover -s tests -t .
cd worker/estacao && python -m unittest discover -s tests -t .
```

Se mexer em tela, rode também os testes de ponta a ponta em `e2e/` (ver [`.github/workflows/testes.yml`](.github/workflows/testes.yml)).

No pull request, explique o que mudou e por quê, e cite a issue, se houver. O workflow de testes roda sozinho.

Ao contribuir, você concorda que sua contribuição seja distribuída sob a licença do projeto, a [AGPL-3.0](LICENSE) ou posterior.
