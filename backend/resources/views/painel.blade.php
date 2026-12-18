@extends('layouts.app')

@php
    $fmt = fn ($n) => number_format((int) $n, 0, ',', '.');
    // Largura e altura por classe (a CSP não aceita style inline): arredonda para múltiplos de 5.
    $pct = fn ($p) => max(0, min(100, (int) (round($p / 5) * 5)));
    $maiorMes = max(1, collect($dados['evolucao'])->max('total'));
    $nomeOrgao = $orgao?->nome_curto ?: $orgao?->nome;
@endphp

@section('titulo', 'Painel')

@section('conteudo')
<section class="painel-arquivo" aria-labelledby="titulo-painel">
    <div class="leitor-cab">
        <div>
            <h1 id="titulo-painel">Painel do arquivo</h1>
            <p class="ajuda">
                @if ($dados['total'] === 0)
                    Nenhum volume liberado para o seu perfil ainda. Os documentos enviados pela Digitalização aparecem aqui depois da conferência.
                @else
                    Você tem acesso a {{ $fmt($dados['total']) }} {{ $dados['total'] === 1 ? 'volume' : 'volumes' }} do acervo{{ $nomeOrgao ? ' de '.$nomeOrgao : '' }};
                    {{ $dados['percentual'] }}% {{ $dados['certificados'] === 1 ? 'já vale' : 'já valem' }} como o original em meio digital.
                @endif
            </p>
        </div>
        <div class="acoes"><a class="btn btn-primario btn-sm" href="{{ route('inicio') }}">Explorar o acervo</a></div>
    </div>

    <ul class="kpis" aria-label="Resumo">
        <li class="kpi ok"><span class="ico">@include('plataforma._icone', ['i' => 'ativo'])</span><div><b>{{ $fmt($dados['certificados']) }}</b><span>{{ $dados['certificados'] === 1 ? 'volume certificado' : 'volumes certificados' }}</span><span class="kpi-d">{{ $dados['certificados_semana'] ? '+'.$fmt($dados['certificados_semana']).' nesta semana' : 'nenhum nesta semana' }}</span></div></li>
        <li class="kpi"><span class="ico">@include('plataforma._icone', ['i' => 'paginas'])</span><div><b>{{ $fmt($dados['paginas_dia']) }}</b><span>páginas digitalizadas por dia</span><span class="kpi-d">média dos últimos 7 dias ({{ $fmt($dados['paginas_7_dias']) }} no total)</span></div></li>
        @if ($dados['fila'] !== null)
            @php($fila = $dados['fila'])
            <li class="kpi {{ $fila['ocr_falhou'] ? 'critico' : ($fila['para_conferir'] ? 'atencao' : 'ok') }}"><span class="ico">@include('plataforma._icone', ['i' => 'implantacao'])</span><div><b>{{ $fmt($fila['para_conferir']) }}</b><span>aguardando conferência</span><span class="kpi-d">
                {{ $fila['ocr_falhou'] ? $fmt($fila['ocr_falhou']).' com falha no OCR' : ($fila['lendo'] ? $fmt($fila['lendo']).' sendo lido pelo OCR' : 'nenhuma falha no OCR') }}
                · <a href="{{ route('digitalizacao') }}">Digitalização</a></span></div></li>
        @else
            <li class="kpi {{ $dados['em_andamento'] ? 'atencao' : 'ok' }}"><span class="ico">@include('plataforma._icone', ['i' => 'implantacao'])</span><div><b>{{ $fmt($dados['em_andamento']) }}</b><span>volumes em andamento</span><span class="kpi-d">ainda sem certificação</span></div></li>
        @endif
        @if ($dados['lai'] !== null)
            @php($lai = $dados['lai'])
            @php($dias = $lai['dias_mais_antigo'])
            <li class="kpi {{ $dias !== null && $dias < 0 ? 'critico' : ($dias !== null && $dias <= 5 ? 'atencao' : 'ok') }}"><span class="ico">@include('plataforma._icone', ['i' => 'lai'])</span><div><b>{{ $fmt($lai['abertos']) }}</b><span>pedidos LAI em aberto</span><span class="kpi-d">
                @if ($dias === null) nenhum prazo correndo @elseif ($dias < 0) o mais antigo venceu há {{ abs($dias) }} {{ abs($dias) === 1 ? 'dia' : 'dias' }} @elseif ($dias === 0) o mais antigo vence hoje @else o mais antigo vence em {{ $dias }} {{ $dias === 1 ? 'dia' : 'dias' }} @endif
                · <a href="{{ route('lai') }}">Pedidos LAI</a></span></div></li>
        @endif
    </ul>

    <div class="painel-grade">
        <section class="cartao painel-bloco" aria-labelledby="t-fundos">
            <h2 id="t-fundos">Certificação por fundo</h2>
            @if ($dados['por_fundo'])
                <table class="tabela painel-fundos">
                    <thead><tr><th scope="col">Fundo</th><th scope="col">Progresso</th><th scope="col" class="num">Volumes</th></tr></thead>
                    <tbody>
                        @foreach ($dados['por_fundo'] as $f)
                            <tr>
                                <td><span class="sigla">{{ $f['sigla'] }}</span> {{ $f['nome'] }}</td>
                                <td><span class="barra larga" role="img" aria-label="{{ $f['percentual'] }}% certificado"><i class="pct-{{ $pct($f['percentual']) }}"></i></span><span class="barra-rotulo">{{ $f['percentual'] }}% · {{ $fmt($f['certificados']) }} de {{ $fmt($f['total']) }}</span></td>
                                <td class="num">{{ $fmt($f['total']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <p class="vazio">Nenhum volume liberado para este perfil. Peça acesso à gestora do arquivo.</p>
            @endif
        </section>

        <section class="cartao painel-bloco" aria-labelledby="t-atencao">
            <h2 id="t-atencao">Precisa da sua atenção</h2>
            @php($temAtencao = $dados['alertas'] || ($dados['fila'] && ($dados['fila']['para_conferir'] || $dados['fila']['ocr_falhou'])) || ($dados['fila'] && $dados['em_andamento']))
            @if ($temAtencao)
                <ul class="painel-atencao">
                    @if ($dados['fila'] && $dados['fila']['ocr_falhou'])
                        <li><span class="selo critico">OCR</span> {{ $fmt($dados['fila']['ocr_falhou']) }} {{ $dados['fila']['ocr_falhou'] === 1 ? 'arquivo não foi lido' : 'arquivos não foram lidos' }} pelo OCR. <a href="{{ route('digitalizacao') }}">Tentar de novo</a></li>
                    @endif
                    @if ($dados['fila'] && $dados['fila']['para_conferir'])
                        <li><span class="selo atencao">Conferência</span> {{ $fmt($dados['fila']['para_conferir']) }} {{ $dados['fila']['para_conferir'] === 1 ? 'documento espera' : 'documentos esperam' }} conferência. <a href="{{ route('digitalizacao.conferencia') }}">Conferir</a></li>
                    @endif
                    @if ($dados['fila'] && $dados['em_andamento'])
                        <li><span class="selo atencao">Certificação</span> {{ $fmt($dados['em_andamento']) }} {{ $dados['em_andamento'] === 1 ? 'volume ainda não foi certificado' : 'volumes ainda não foram certificados' }}. <a href="{{ route('digitalizacao') }}">Ver na Digitalização</a></li>
                    @endif
                    @foreach ($dados['alertas'] as $a)
                        <li><span class="selo {{ $a['nivel'] }}">{{ $a['rotulo'] }}</span> {{ $a['mensagem'] }}@if ($a['vence_em']) <small>(prazo {{ $a['vence_em'] }})</small>@endif</li>
                    @endforeach
                </ul>
            @else
                <p class="vazio">Nada pede sua atenção agora. Confira o <a href="{{ route('inicio') }}">acervo</a>.</p>
            @endif
        </section>

        @if ($dados['meta'] !== null)
            @php($meta = $dados['meta'])
            <section class="cartao painel-bloco" aria-labelledby="t-meta">
                <h2 id="t-meta">Meta do mês</h2>
                <p class="painel-meta-l"><span>Páginas certificadas no mês</span><span>{{ $fmt($meta['paginas']) }} de {{ $fmt($meta['franquia']) }} · {{ $meta['percentual'] }}%</span></p>
                <span class="barra larga {{ $meta['percentual'] > 100 ? 'atencao' : '' }}" role="progressbar" aria-label="Páginas certificadas no mês" aria-valuemin="0" aria-valuemax="{{ $meta['franquia'] }}" aria-valuenow="{{ $meta['paginas'] }}"><i class="pct-{{ $pct($meta['percentual']) }}"></i></span>
                <p class="ajuda">A franquia mensal de páginas vem do contrato vigente.@if ($meta['percentual'] > 100) Franquia do mês ultrapassada.@endif</p>
            </section>
        @endif

        <section class="cartao painel-bloco" aria-labelledby="t-evolucao">
            <h2 id="t-evolucao">Evolução de 6 meses</h2>
            <p class="ajuda">Volumes certificados por mês.</p>
            <div class="evo" role="img" aria-label="Volumes certificados por mês: {{ collect($dados['evolucao'])->map(fn ($e) => $e['mes'].' '.$e['total'])->implode(', ') }}">
                @foreach ($dados['evolucao'] as $e)
                    <div class="evo-c" aria-hidden="true"><span class="evo-v">{{ $fmt($e['total']) }}</span><span class="evo-b"><i class="alt-{{ $pct($e['total'] / $maiorMes * 100) }}"></i></span><span class="evo-m">{{ $e['mes'] }}</span></div>
                @endforeach
            </div>
        </section>
    </div>
</section>
@endsection
