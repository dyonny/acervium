@extends('layouts.publico')

@section('titulo', 'Portal da transparência do arquivo')
@section('migalhas', 'Acervium · Lei de Acesso à Informação')
@section('acoes')<a class="btn btn-secundario" href="{{ route('termos-lai') }}">@include('plataforma._icone', ['i' => 'lai']) Prazos da LAI</a>@endsection

@section('conteudo')
<p class="aviso info" role="note"><span>
    Documentos do arquivo público publicados em resposta à Lei de Acesso à Informação (Lei 12.527/2011).
    Dados pessoais e de saúde aparecem tarjados, como “[tarjado: CPF]”, e cada versão foi revisada por um servidor antes de ser publicada.
</span></p>

<section class="cartao" aria-label="Busca">
    <div class="cartao-corpo">
        <form method="get" action="{{ route('transparencia') }}" role="search" aria-label="Buscar no portal" class="busca-portal">
            <div class="campo">
                <label for="q">Buscar por assunto ou número do processo</label>
                <input id="q" name="q" type="search" value="{{ $termo }}" maxlength="80">
            </div>
            <button type="submit" class="btn btn-primario">@include('plataforma._icone', ['i' => 'busca']) Buscar</button>
        </form>
    </div>
</section>

<section class="cartao">
    @if ($versoes->isEmpty())
        <p class="vazio">Nenhum documento publicado{{ $termo !== '' ? ' para essa busca' : '' }}.</p>
    @else
        <div class="tabela-rolavel">
            <table class="tabela">
                <caption>Documentos publicados ({{ $versoes->total() }})</caption>
                <thead>
                    <tr><th scope="col">Processo</th><th scope="col">Assunto</th><th scope="col">Secretaria</th><th scope="col" class="num">Volume</th><th scope="col">Publicado em</th></tr>
                </thead>
                <tbody>
                    @foreach ($versoes as $v)
                        <tr>
                            <td><a class="hash" href="{{ route('transparencia.mostrar', $v->id) }}">{{ $v->volume->dossie->numero ?? $v->volume->dossie->codigo }}</a></td>
                            <td>{{ $v->volume->dossie->assunto }}</td>
                            <td>@if ($v->volume->dossie->fundo)<span class="selo marca">{{ $v->volume->dossie->fundo->nome_curto }}</span>@endif</td>
                            <td class="num">{{ $v->volume->numero_volume }}</td>
                            <td>{{ $v->updated_at?->format('d/m/Y') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($versoes->hasPages())
            <nav class="paginacao" aria-label="Páginas de resultados">
                @if ($versoes->previousPageUrl())<a class="btn btn-secundario btn-sm" href="{{ $versoes->previousPageUrl() }}">@include('plataforma._icone', ['i' => 'voltar']) Anterior</a>@else<span></span>@endif
                <span>Página {{ $versoes->currentPage() }} de {{ $versoes->lastPage() }}</span>
                @if ($versoes->nextPageUrl())<a class="btn btn-secundario btn-sm" href="{{ $versoes->nextPageUrl() }}">Próxima @include('plataforma._icone', ['i' => 'avancar'])</a>@else<span></span>@endif
            </nav>
        @endif
    @endif
</section>
@endsection
