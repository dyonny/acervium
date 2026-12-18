@extends('layouts.app')

@php
    $situacoes = \App\Http\Controllers\AcervoController::SITUACOES;
    $seloSituacao = ['certificado' => 'ok', 'aguardando' => 'atencao', 'sem_certificacao' => 'marca', 'bloqueado' => 'critico'];
    $acesso = ['publico' => ['Público', 'ok'], 'restrito' => ['Restrito', 'atencao'], 'sigiloso' => ['Sigiloso', 'critico']];
    $filtrando = collect($filtros)->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty();
@endphp

@section('titulo', 'Acervo')

@section('conteudo')
<section class="explorador acervo" aria-labelledby="titulo-acervo">
    <h1 id="titulo-acervo">Acervo</h1>
    <p class="ajuda">Processos e documentos com volumes, peças e folhas. Cada volume é um PDF/A; abra um processo para ler folha a folha.</p>
    @include('_abas-acervo', ['aba' => 'processos'])

    <form class="filtros" method="get" action="{{ route('acervo.processos') }}" role="search" aria-label="Filtrar processos">
        <div class="campo">
            <label for="q">Código, número, assunto ou interessado</label>
            <input id="q" name="q" type="search" maxlength="120" value="{{ $filtros['q'] ?? '' }}" autocomplete="off">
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
        <div class="campo">
            <label for="classe">Classe</label>
            <select id="classe" name="classe">
                <option value="">Todas</option>
                @foreach ($classes as $c)
                    <option value="{{ $c->id }}" @selected(($filtros['classe'] ?? null) == $c->id)>{{ $c->codigo }} {{ $c->nome }}</option>
                @endforeach
            </select>
        </div>
        <div class="campo campo-curto">
            <label for="ano">Ano</label>
            <select id="ano" name="ano">
                <option value="">Todos</option>
                @foreach ($anos as $a)
                    <option value="{{ $a }}" @selected(($filtros['ano'] ?? null) == $a)>{{ $a }}</option>
                @endforeach
            </select>
        </div>
        <div class="campo campo-curto">
            <label for="situacao">Situação</label>
            <select id="situacao" name="situacao">
                <option value="">Todas</option>
                @foreach ($situacoes as $chave => $rotulo)
                    <option value="{{ $chave }}" @selected(($filtros['situacao'] ?? null) === $chave)>{{ $rotulo }}</option>
                @endforeach
            </select>
        </div>
        <div class="campo campo-curto">
            <label for="acesso">Acesso</label>
            <select id="acesso" name="acesso">
                <option value="">Todos</option>
                @foreach ($acesso as $chave => [$rotulo])
                    <option value="{{ $chave }}" @selected(($filtros['acesso'] ?? null) === $chave)>{{ $rotulo }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="botao">Filtrar</button>
        @if ($filtrando)<a class="botao secundario" href="{{ route('acervo.processos') }}">Limpar</a>@endif
    </form>

    <p class="ajuda" role="status">
        @if ($dossies->total() === 0)
            {{ $filtrando ? 'Nenhum processo com esses filtros. Tire um filtro ou clique em Limpar.' : 'Nenhum processo liberado para o seu perfil ainda. Os documentos enviados pela Digitalização aparecem aqui depois da conferência.' }}
        @else
            {{ number_format($dossies->total(), 0, ',', '.') }} {{ $dossies->total() === 1 ? 'processo' : 'processos' }}@if ($filtrando) de {{ number_format($totalVisivel, 0, ',', '.') }}@endif liberados para o seu perfil.
        @endif
    </p>

    @if ($dossies->total() > 0)
        <div class="tabela-rolagem">
            <table class="tabela tabela-processos">
                <caption class="sr">Processos encontrados</caption>
                <thead>
                    <tr>
                        <th scope="col">Processo</th><th scope="col">Assunto e interessado</th><th scope="col">Secretaria · classe</th>
                        <th scope="col" class="num">Volumes</th><th scope="col" class="num">Folhas</th><th scope="col">Situação</th><th scope="col">Acesso</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($dossies as $d)
                        @php $sit = \App\Http\Controllers\AcervoController::situacao($d); @endphp
                        <tr>
                            <td><a href="{{ route('leitor', $d->codigo) }}"><b>{{ $d->natureza === 'processo' ? 'Processo' : 'Documento' }} {{ $d->numero ?: $d->codigo }}</b></a>
                                <small class="mono">{{ $d->codigo }}</small></td>
                            <td>{{ $d->assunto }}@if ($d->interessado)<small>{{ $d->interessado }}</small>@endif</td>
                            <td>{{ $d->fundo?->sigla }}<small>{{ $d->classe?->codigo }} {{ $d->classe?->nome }}</small></td>
                            <td class="num">{{ $d->volumes_count }}</td>
                            <td class="num">{{ number_format((int) $d->volumes_sum_folhas_declaradas, 0, ',', '.') }}</td>
                            <td><span class="selo {{ $seloSituacao[$sit] }}">{{ $situacoes[$sit] }}</span></td>
                            <td><span class="selo {{ $acesso[$d->sigilo][1] ?? '' }}">{{ $acesso[$d->sigilo][0] ?? $d->sigilo }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($dossies->hasPages())
            <nav class="paginacao" aria-label="Páginas">
                @if ($dossies->onFirstPage())<span class="botao secundario" aria-disabled="true">Anterior</span>@else<a class="botao secundario" href="{{ $dossies->previousPageUrl() }}">Anterior</a>@endif
                <span>Página {{ $dossies->currentPage() }} de {{ $dossies->lastPage() }}</span>
                @if ($dossies->hasMorePages())<a class="botao secundario" href="{{ $dossies->nextPageUrl() }}">Próxima</a>@else<span class="botao secundario" aria-disabled="true">Próxima</span>@endif
            </nav>
        @endif
    @endif
</section>
@endsection
