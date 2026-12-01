<?php

/*
|--------------------------------------------------------------------------
| Proxies confiáveis (TRUSTED_PROXIES)
|--------------------------------------------------------------------------
| Em produção o Acervium fica atrás de um proxy reverso (nginx, balanceador, Cloudflare). Sem dizer quem é o
| proxy, o Laravel vê o IP dele em todo pedido: os limites por IP (login, formulário de proposta) passam a valer
| para todo mundo junto, e o HTTPS do proxy não é reconhecido (sem HSTS, links em http://).
|
| Informe os IPs ou faixas do proxy, separados por vírgula (ex.: "10.0.0.5" ou "10.0.0.0/8,172.16.0.0/12").
| Use "*" só se o servidor não aceitar conexão direta de fora (só o proxy chega nele).
| Vazio (padrão): nenhum proxy é confiável e os cabeçalhos X-Forwarded-* são ignorados, então ninguém
| consegue forjar o próprio IP mandando esses cabeçalhos.
|
| Lido pelo middleware TrustProxies do Laravel (config('trustedproxy.proxies')).
*/

return [

    'proxies' => env('TRUSTED_PROXIES') ?: null,

];
