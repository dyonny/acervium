Novo pedido de proposta pelo site (acervium.com.br).

Nome: {{ $pedido->nome }}
Cargo: {{ $pedido->cargo ?: 'não informado' }}
Órgão: {{ $pedido->orgao }}{{ $pedido->uf ? ' ('.$pedido->uf.')' : '' }}
E-mail: {{ $pedido->email }}
WhatsApp: {{ $pedido->whatsapp ?: 'não informado' }}
Tamanho do arquivo: {{ $pedido->rotuloTamanho() }}

Mensagem:
{{ $pedido->mensagem ?: '(sem mensagem)' }}

Consentimento LGPD registrado em {{ $pedido->consentimento_em->timezone('America/Sao_Paulo')->format('d/m/Y H:i') }}.
Pedido nº {{ $pedido->id }}. Prazo prometido no site: resposta em até 2 dias úteis.
