@extends('layouts.plataforma')

@section('titulo', 'Pedidos de proposta')
@section('cabecalho', 'Pedidos de proposta')
@section('migalhas', 'Acervium · Site público · Formulário "Pedir proposta"')

@section('conteudo')
@php
    $num = fn ($n) => number_format($n, 0, ',', '.');
    $anos = intdiv($retencaoDias, 365);
@endphp

<ul class="kpis" aria-label="Resumo dos pedidos">
    <li class="kpi"><span class="ico">@include('plataforma._icone', ['i' => 'propostas'])</span><div><b>{{ $num($total) }}</b><span>pedidos guardados</span></div></li>
    <li class="kpi ok"><span class="ico">@include('plataforma._icone', ['i' => 'propostas'])</span><div><b>{{ $num($ultimos30) }}</b><span>nos últimos 30 dias</span></div></li>
    <li class="kpi {{ $semAviso ? 'atencao' : 'ok' }}"><span class="ico">@include('plataforma._icone', ['i' => 'alerta'])</span><div><b>{{ $num($semAviso) }}</b><span>sem aviso por e-mail</span></div></li>
</ul>

<p class="aviso info" role="note"><span>Dados pessoais de quem pediu proposta: use só para responder o pedido. Cada pedido é apagado
    automaticamente {{ $anos >= 1 ? $anos.' '.($anos === 1 ? 'ano' : 'anos') : $retencaoDias.' dias' }} depois de recebido (LGPD). Esta consulta fica registrada na auditoria.</span></p>

<section class="cartao" aria-labelledby="t-propostas">
    <div class="tabela-rolavel">
        <table class="tabela">
            <caption id="t-propostas">Pedidos recebidos, do mais novo para o mais antigo</caption>
            <thead>
                <tr>
                    <th scope="col">Recebido em</th><th scope="col">Quem pediu</th><th scope="col">Órgão</th><th scope="col">Contato</th>
                    <th scope="col">Tamanho do arquivo</th><th scope="col">Mensagem</th><th scope="col">Aviso por e-mail</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($pedidos as $p)
                    <tr>
                        <td class="mono">{{ $p->created_at->timezone('America/Sao_Paulo')->format('d/m/Y H:i') }}</td>
                        <td><b>{{ $p->nome }}</b>@if ($p->cargo)<br><span class="suave">{{ $p->cargo }}</span>@endif</td>
                        <td>{{ $p->orgao }}@if ($p->uf) <span class="suave">({{ $p->uf }})</span>@endif</td>
                        <td>
                            <a href="mailto:{{ $p->email }}">{{ $p->email }}</a>
                            @if ($p->whatsapp)<br><span class="suave">WhatsApp {{ $p->whatsapp }}</span>@endif
                        </td>
                        <td>{{ $p->rotuloTamanho() }}</td>
                        <td>
                            @if ($p->mensagem)
                                <details><summary>Ver mensagem</summary><p class="mensagem-pedido">{{ $p->mensagem }}</p></details>
                            @else
                                <span class="suave">—</span>
                            @endif
                        </td>
                        <td>
                            @if ($p->email_enviado_em)
                                <span class="selo ok">Enviado</span>
                            @else
                                <span class="selo atencao">Não enviado</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7">Nenhum pedido de proposta recebido ainda.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($pedidos->hasPages())
        <nav class="paginacao" aria-label="Páginas dos pedidos">
            <span>Página {{ $pedidos->currentPage() }} de {{ $pedidos->lastPage() }}</span>
            <span>
                @if (! $pedidos->onFirstPage())<a href="{{ $pedidos->previousPageUrl() }}">Anterior</a>@endif
                @if ($pedidos->hasMorePages())<a href="{{ $pedidos->nextPageUrl() }}">Próxima</a>@endif
            </span>
        </nav>
    @endif
</section>
@endsection
