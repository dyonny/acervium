@extends('layouts.plataforma')

@section('titulo', 'Painel da plataforma')
@section('cabecalho', 'Painel da plataforma')
@section('migalhas', 'Acervium · Clientes, contratos, uso e preservação digital')
@section('acoes')
    <a class="btn btn-destaque" href="{{ route('plataforma.novo') }}">@include('plataforma._icone', ['i' => 'mais']) Novo cliente</a>
@endsection

@section('conteudo')
@php
    $gb = fn ($b) => $b === null ? '—' : number_format($b / 1073741824, 2, ',', '.').' GB';
    $num = fn ($n) => $n === null ? '—' : number_format($n, 0, ',', '.');
    $pct = fn ($p) => 'pct-'.max(0, min(100, (int) (round(((float) $p) / 5) * 5)));
    $nivel = fn ($p) => $p === null ? '' : ($p >= 90 ? 'critico' : ($p >= 80 ? 'atencao' : ''));
    $criticos = $resumos->sum(fn ($r) => collect($r['alertas'])->where('nivel', 'critico')->count());
    $atencao = $resumos->sum(fn ($r) => collect($r['alertas'])->where('nivel', 'atencao')->count());
    $situacaoSelo = ['ativo' => 'ok', 'implantacao' => 'marca', 'suspenso' => 'critico', 'encerramento' => 'atencao', 'encerrado' => ''];
@endphp

<ul class="kpis" aria-label="Resumo">
    <li class="kpi"><span class="ico">@include('plataforma._icone', ['i' => 'clientes'])</span><div><b>{{ $resumos->count() }}</b><span>clientes</span></div></li>
    <li class="kpi ok"><span class="ico">@include('plataforma._icone', ['i' => 'ativo'])</span><div><b>{{ $resumos->where('situacao', 'ativo')->count() }}</b><span>ativos</span></div></li>
    <li class="kpi"><span class="ico">@include('plataforma._icone', ['i' => 'implantacao'])</span><div><b>{{ $resumos->where('situacao', 'implantacao')->count() }}</b><span>em implantação</span></div></li>
    <li class="kpi {{ $criticos ? 'critico' : 'ok' }}"><span class="ico">@include('plataforma._icone', ['i' => 'alerta'])</span><div><b>{{ $criticos }}</b><span>alertas críticos</span></div></li>
    <li class="kpi {{ $atencao ? 'atencao' : 'ok' }}"><span class="ico">@include('plataforma._icone', ['i' => 'alerta'])</span><div><b>{{ $atencao }}</b><span>alertas de atenção</span></div></li>
</ul>

<section class="cartao" id="clientes" aria-labelledby="t-clientes">
    <div class="tabela-rolavel">
        <table class="tabela">
            <caption id="t-clientes">Clientes</caption>
            <thead>
                <tr>
                    <th scope="col">Cliente</th><th scope="col">Situação</th><th scope="col">Plano</th><th scope="col">Contrato até</th>
                    <th scope="col">Armazenamento</th><th scope="col" class="num">Páginas no mês</th><th scope="col">Implantação</th><th scope="col">Sistema</th><th scope="col">Alertas</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($resumos as $r)
                    @php
                        $c = collect($r['alertas'])->where('nivel', 'critico')->count();
                        $a = collect($r['alertas'])->where('nivel', 'atencao')->count();
                        $p = $r['ocupacao']['percentual'];
                        $codPlano = $r['plano'] ? \Illuminate\Support\Str::slug($r['plano']) : 'nenhum';
                    @endphp
                    <tr>
                        <td>
                            <div class="cliente-cel">
                                <span class="sigla" aria-hidden="true">{{ mb_substr($r['sigla'], 0, 5) }}</span>
                                <div><a href="{{ route('plataforma.cliente', $r['id']) }}">{{ $r['nome'] }}</a><small>{{ $r['sigla'] }}</small></div>
                            </div>
                        </td>
                        <td><span class="selo {{ $situacaoSelo[$r['situacao']] ?? '' }}">{{ $r['situacao_rotulo'] }}</span></td>
                        <td><span class="plano {{ $codPlano }}">{{ $r['plano'] ?? 'Sem contrato' }}</span></td>
                        <td>
                            @if ($r['contrato'])
                                {{ \Illuminate\Support\Carbon::parse($r['contrato']['fim'])->format('d/m/Y') }}
                                @if ($r['contrato']['dias'] <= 90)<br><span class="selo {{ $r['contrato']['dias'] <= 30 ? 'critico' : 'atencao' }}">{{ $r['contrato']['dias'] }} dias</span>@endif
                            @else
                                —
                            @endif
                        </td>
                        <td>
                            @if ($p !== null)
                                <span class="barra {{ $nivel($p) }}" aria-hidden="true"><i class="{{ $pct($p) }}"></i></span><span class="barra-rotulo">{{ number_format($p, 1, ',', '.') }}%</span>
                                <span class="sr">{{ number_format($p, 1, ',', '.') }}% do contratado</span>
                            @else
                                {{ $gb($r['ocupacao']['usado_bytes']) }}
                            @endif
                        </td>
                        <td class="num">{{ $num($r['paginas_mes']) }}@if ($r['franquia_paginas_mes'])<br><small class="ajuda">de {{ $num($r['franquia_paginas_mes']) }}</small>@endif</td>
                        <td>{{ $r['implantacao']['feitas'] }} de {{ $r['implantacao']['total'] }}</td>
                        <td>
                            @if (in_array($r['situacao'], \App\Support\OrgaoAtual::SITUACOES_SEM_ACESSO, true))
                                <small class="ajuda">Sem acesso</small>
                            @else
                                <form method="post" action="{{ route('plataforma.cliente.acessar', $r['id']) }}">@csrf<button type="submit" class="btn btn-secundario btn-sm">Acessar<span class="sr"> o sistema de {{ $r['nome'] }}</span></button></form>
                            @endif
                        </td>
                        <td>
                            @if ($c)<span class="selo critico">{{ $c }} crítico(s)</span>@endif
                            @if ($a)<span class="selo atencao">{{ $a }} de atenção</span>@endif
                            @if (! $c && ! $a)<span class="selo ok">Nenhum</span>@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="vazio">Nenhum cliente cadastrado. Comece em “Novo cliente”.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

<section class="cartao" aria-labelledby="t-alertas-plataforma">
    <div class="cartao-cab"><div><h2 id="t-alertas-plataforma">Alertas</h2><p>Críticos primeiro. Franquia passada avisa, mas não interrompe o serviço.</p></div></div>
    @php($todos = $resumos->flatMap(fn ($r) => collect($r['alertas'])->map(fn ($x) => $x + ['cliente' => $r['nome'], 'id' => $r['id']]))->sortBy(fn ($x) => $x['nivel'] === 'critico' ? 0 : 1)->values())
    @if ($todos->isEmpty())
        <p class="vazio">Nenhum alerta.</p>
    @else
        <ul class="alertas">
            @foreach ($todos as $x)
                <li><span class="selo {{ $x['nivel'] }}">{{ $x['nivel'] === 'critico' ? 'Crítico' : 'Atenção' }}</span>
                    <span><a href="{{ route('plataforma.cliente', $x['id']) }}">{{ $x['cliente'] }}</a>: {{ $x['texto'] }}</span></li>
            @endforeach
        </ul>
    @endif
</section>
@endsection
