@extends('layouts.app')

@section('titulo', 'Painel da plataforma')

@section('conteudo')
@php
    $gb = fn ($b) => $b === null ? '—' : number_format($b / 1073741824, 2, ',', '.').' GB';
    $num = fn ($n) => $n === null ? '—' : number_format($n, 0, ',', '.');
    $criticos = $resumos->sum(fn ($r) => collect($r['alertas'])->where('nivel', 'critico')->count());
    $atencao = $resumos->sum(fn ($r) => collect($r['alertas'])->where('nivel', 'atencao')->count());
@endphp
<section aria-labelledby="titulo-plataforma">
    <h1 id="titulo-plataforma">Painel da plataforma</h1>
    <p class="ajuda">Clientes do Acervium, contratos, uso e preservação digital. Este painel mostra números e configuração, nunca o conteúdo dos documentos dos clientes.</p>
    @if (session('status'))
        <p class="entrada-aviso" role="status">{{ session('status') }}</p>
    @endif

    <ul class="numeros" aria-label="Resumo">
        <li class="numero"><b>{{ $resumos->count() }}</b><span>clientes</span></li>
        <li class="numero"><b>{{ $resumos->where('situacao', 'ativo')->count() }}</b><span>ativos</span></li>
        <li class="numero"><b>{{ $resumos->where('situacao', 'implantacao')->count() }}</b><span>em implantação</span></li>
        <li class="numero{{ $criticos ? ' critico' : '' }}"><b>{{ $criticos }}</b><span>alertas críticos</span></li>
        <li class="numero"><b>{{ $atencao }}</b><span>alertas de atenção</span></li>
    </ul>

    <p><a class="botao" href="{{ route('plataforma.novo') }}">Novo cliente</a></p>

    <div class="tabela-rolavel">
        <table class="tabela">
            <caption>Clientes</caption>
            <thead>
                <tr>
                    <th scope="col">Cliente</th><th scope="col">Situação</th><th scope="col">Plano</th><th scope="col">Contrato até</th>
                    <th scope="col">Armazenamento</th><th scope="col">Páginas no mês</th><th scope="col">Implantação</th><th scope="col">Alertas</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($resumos as $r)
                    @php($c = collect($r['alertas'])->where('nivel', 'critico')->count())
                    @php($a = collect($r['alertas'])->where('nivel', 'atencao')->count())
                    <tr>
                        <td><a href="{{ route('plataforma.cliente', $r['id']) }}">{{ $r['nome'] }}</a> <span class="ajuda">({{ $r['sigla'] }})</span></td>
                        <td>{{ $r['situacao_rotulo'] }}</td>
                        <td>{{ $r['plano'] ?? 'Sem contrato' }}</td>
                        <td>{{ $r['contrato'] ? \Illuminate\Support\Carbon::parse($r['contrato']['fim'])->format('d/m/Y') : '—' }}</td>
                        <td>
                            @if ($r['ocupacao']['percentual'] !== null)
                                <meter min="0" max="100" low="80" high="90" optimum="10" value="{{ $r['ocupacao']['percentual'] }}" aria-label="Ocupação do armazenamento de {{ $r['sigla'] }}"></meter>
                                {{ number_format($r['ocupacao']['percentual'], 1, ',', '.') }}%
                            @else
                                {{ $gb($r['ocupacao']['usado_bytes']) }}
                            @endif
                        </td>
                        <td>{{ $num($r['paginas_mes']) }}{{ $r['franquia_paginas_mes'] ? ' de '.$num($r['franquia_paginas_mes']) : '' }}</td>
                        <td>{{ $r['implantacao']['feitas'] }} de {{ $r['implantacao']['total'] }}</td>
                        <td>
                            @if ($c)<span class="selo critico">{{ $c }} crítico(s)</span>@endif
                            @if ($a)<span class="selo atencao">{{ $a }} de atenção</span>@endif
                            @if (! $c && ! $a)<span class="selo ok">Nenhum</span>@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8">Nenhum cliente cadastrado.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <section class="painel" aria-labelledby="t-alertas-plataforma">
        <h2 id="t-alertas-plataforma">Alertas</h2>
        @php($todos = $resumos->flatMap(fn ($r) => collect($r['alertas'])->map(fn ($x) => $x + ['cliente' => $r['nome'], 'id' => $r['id']]))->sortBy(fn ($x) => $x['nivel'] === 'critico' ? 0 : 1)->values())
        @if ($todos->isEmpty())
            <p>Nenhum alerta.</p>
        @else
            <ul class="lista-alertas">
                @foreach ($todos as $x)
                    <li><span class="selo {{ $x['nivel'] }}">{{ $x['nivel'] === 'critico' ? 'Crítico' : 'Atenção' }}</span>
                        <a href="{{ route('plataforma.cliente', $x['id']) }}">{{ $x['cliente'] }}</a>: {{ $x['texto'] }}</li>
                @endforeach
            </ul>
        @endif
    </section>
</section>
@endsection
