@extends('layouts.app')

@section('titulo', 'Meu contrato')

@section('conteudo')
@php
    $gb = fn ($b) => $b === null ? '—' : number_format($b / 1073741824, 2, ',', '.').' GB';
    $num = fn ($n) => $n === null ? '—' : number_format($n, 0, ',', '.');
    $data = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d/m/Y') : '—';
@endphp
<section aria-labelledby="titulo-contrato">
    <h1 id="titulo-contrato">Meu contrato</h1>
    <p class="ajuda">Plano, vigência, franquias e uso do {{ $orgao->nome }} no Acervium. Só leitura: alterações são feitas pela equipe da plataforma e aparecem na Auditoria.</p>

    <section class="painel" aria-labelledby="t-mc-contrato">
        <h2 id="t-mc-contrato">Contrato e plano</h2>
        @if ($contrato)
            <dl class="ficha2">
                <dt>Contrato</dt><dd>{{ $contrato->numero }}</dd>
                <dt>Plano</dt><dd>{{ $contrato->plano->nome }}: {{ $contrato->plano->descricao }}</dd>
                <dt>Vigência</dt><dd>{{ $data($contrato->inicio) }} a {{ $data($contrato->fimVigente()) }}
                    @if ($contrato->diasParaVencer() <= 90) <span class="selo atencao">vence em {{ $contrato->diasParaVencer() }} dia(s)</span>@endif</dd>
                <dt>Atendimento</dt><dd>{{ number_format($contrato->plano->sla_disponibilidade, 2, ',', '.') }}% de disponibilidade; resposta em até {{ $contrato->plano->sla_atendimento_horas }} h</dd>
            </dl>
        @else
            <p>Não há contrato vigente. Fale com a equipe do Acervium.</p>
        @endif
    </section>

    <section class="painel" aria-labelledby="t-mc-uso">
        <h2 id="t-mc-uso">Franquias e uso</h2>
        <div class="tabela-rolavel"><table class="tabela">
            <caption class="sr">Uso em relação às franquias</caption>
            <thead><tr><th scope="col">Item</th><th scope="col">Usado</th><th scope="col">Contratado</th></tr></thead>
            <tbody>
                <tr><th scope="row">Páginas certificadas neste mês</th><td>{{ $num($resumo['paginas_mes']) }}</td><td>{{ $num($resumo['franquia_paginas_mes']) }}</td></tr>
                <tr><th scope="row">Armazenamento</th><td>{{ $gb($resumo['ocupacao']['usado_bytes']) }}{{ $resumo['ocupacao']['percentual'] !== null ? ' ('.number_format($resumo['ocupacao']['percentual'], 1, ',', '.').'%)' : '' }}</td><td>{{ $gb($resumo['ocupacao']['contratado_bytes']) }}</td></tr>
                <tr><th scope="row">Usuários ativos</th><td>{{ $resumo['usuarios'] }}</td><td>{{ $resumo['franquia_usuarios'] ?? '—' }}</td></tr>
                <tr><th scope="row">Estações de escaneamento</th><td>{{ $resumo['estacoes'] }}</td><td>{{ $resumo['franquia_estacoes'] ?? '—' }}</td></tr>
            </tbody>
        </table></div>
        <p class="ajuda">Passar da franquia não interrompe o serviço; gera aviso e, conforme o contrato, cobrança de excedente.</p>
    </section>

    <section class="painel" aria-labelledby="t-mc-modulos">
        <h2 id="t-mc-modulos">Módulos</h2>
        <ul class="lista-modulos">
            @foreach (\App\Support\Modulos::CATALOGO as $m => $rotulo)
                <li>{!! $resumo['modulos'][$m] ? '<span class="selo ok">Incluído</span>' : '<span class="selo">Não incluído</span>' !!} {{ $rotulo }}</li>
            @endforeach
        </ul>
    </section>

    <section class="painel" aria-labelledby="t-mc-preservacao">
        <h2 id="t-mc-preservacao">Preservação digital</h2>
        <ul>
            @forelse ($orgao->locais as $l)
                <li><b>{{ \App\Models\LocalArmazenamento::PAPEIS[$l->papel] ?? $l->papel }}</b>: {{ $l->regiao }}{{ $l->bloqueio_exclusao ? ', com bloqueio contra exclusão' : '' }} · {{ \App\Models\LocalArmazenamento::SITUACOES[$l->situacao] ?? $l->situacao }}
                    @if ($l->ultimo_backup_em) · último backup em {{ $l->ultimo_backup_em->format('d/m/Y') }}@endif</li>
            @empty
                <li>Nenhum local de armazenamento cadastrado.</li>
            @endforelse
        </ul>
        <p>Última verificação de integridade:
            @if ($resumo['integridade'])
                {{ \Illuminate\Support\Carbon::parse($resumo['integridade']['em'])->format('d/m/Y') }}, {{ $num($resumo['integridade']['conferidos']) }} arquivo(s) conferido(s){{ $resumo['integridade']['falhas'] ? ', '.$resumo['integridade']['falhas'].' com problema' : ', todos íntegros' }}.
            @else
                ainda não feita.
            @endif
        </p>
    </section>

    @if ($orgao->etapas->isNotEmpty())
        <section class="painel" aria-labelledby="t-mc-implantacao">
            <h2 id="t-mc-implantacao">Implantação</h2>
            <ol class="etapas">
                @foreach ($orgao->etapas as $e)
                    <li>{{ $e->nome }}: {{ $e->realizado_em ? 'concluída em '.$e->realizado_em->format('d/m/Y') : ($e->previsto_em ? 'prevista para '.$e->previsto_em->format('d/m/Y') : 'a programar') }}</li>
                @endforeach
            </ol>
        </section>
    @endif
</section>
@endsection
