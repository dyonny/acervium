@extends('layouts.app')

@php
    $acesso = ['restrito' => ['Restrito', 'atencao'], 'sigiloso' => ['Sigiloso', 'critico']];
    $filtrando = filled($filtros['fundo'] ?? null) || filled($filtros['ano'] ?? null);
@endphp

@section('titulo', 'Busca nas folhas')

@section('conteudo')
<section class="explorador acervo busca-folhas" aria-labelledby="titulo-acervo">
    <h1 id="titulo-acervo">Acervo</h1>
    <p class="ajuda">Procura no texto de cada folha, lido pelo OCR. Cada resultado aponta a folha e abre o leitor nela, com o termo em destaque. Você só vê o que o seu perfil pode abrir.</p>
    @include('_abas-acervo', ['aba' => 'busca'])

    @if ($errors->any())
        <div class="aviso" role="alert"><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    <form class="filtros" method="get" action="{{ route('acervo.busca') }}" role="search" aria-label="Buscar nas folhas">
        <div class="campo campo-largo">
            <label for="q">O que você procura?</label>
            <input id="q" name="q" type="search" minlength="2" maxlength="200" value="{{ $q }}" autocomplete="off" @if ($q === '') autofocus @endif>
        </div>
        <div class="campo">
            <label for="fundo">Secretaria</label>
            <select id="fundo" name="fundo">
                <option value="">Todas</option>
                @foreach ($fundos as $f)
                    <option value="{{ $f->id }}" @selected(($filtros['fundo'] ?? null) == $f->id)>{{ $f->nome_curto }}</option>
                @endforeach
            </select>
        </div>
        <div class="campo campo-curto">
            <label for="ano">Ano</label>
            <input id="ano" name="ano" type="number" min="1800" max="2100" inputmode="numeric" value="{{ $filtros['ano'] ?? '' }}">
        </div>
        <button type="submit" class="botao">Buscar</button>
    </form>
    <p class="ajuda">Busca por palavras, sem diferença de maiúsculas e acentos. Todas as palavras precisam estar na mesma folha.</p>

    @if ($resultado !== null)
        <section class="cartao res-folhas-cartao" aria-labelledby="t-folhas">
            <h2 id="t-folhas">Folhas
                <span class="ajuda" role="status">
                    @if ($resultado['total'] === 0)
                        nenhuma
                    @else
                        {{ number_format($resultado['total'], 0, ',', '.') }} {{ $resultado['total'] === 1 ? 'folha' : 'folhas' }}{{ $resultado['total'] > count($resultado['folhas']) ? ', mostrando as '.count($resultado['folhas']).' primeiras: refine a busca para ver as outras' : '' }}
                    @endif
                </span>
            </h2>
            @if ($resultado['folhas'])
                <ol class="res-folhas">
                    @foreach ($resultado['folhas'] as $f)
                        <li>
                            <a href="{{ route('leitor', [$f['dossie'], 'volume' => $f['volume'], 'folha' => $f['folha'], 'termo' => $q]) }}">{{ $f['rotulo'] }}</a>
                            <span class="res-info">
                                {{ $f['peca'] ? '· '.$f['peca'] : '' }}
                                {{ $f['secretaria'] ? '· '.$f['secretaria'] : '' }}
                            </span>
                            @isset($acesso[$f['sigilo']])<span class="selo {{ $acesso[$f['sigilo']][1] }}">{{ $acesso[$f['sigilo']][0] }}</span>@endisset
                            {{-- Cada parte é escapada com e(); só a marcação <mark> é nossa. --}}
                            <p class="trecho">{!! collect(\App\Busca\Trecho::partes($f['trecho'], $resultado['termos']))->map(fn ($p) => $p[1] ? '<mark>'.e($p[0]).'</mark>' : e($p[0]))->implode('') !!}</p>
                        </li>
                    @endforeach
                </ol>
            @else
                <p class="vazio">Nenhuma folha com "{{ $q }}"{{ $filtrando ? ' com esses filtros' : '' }}. Tente outro termo{{ $filtrando ? ', tire um filtro' : '' }} ou <a href="{{ route('acervo.processos') }}">abra a lista de processos</a>.</p>
            @endif
        </section>
    @endif
</section>
@endsection
