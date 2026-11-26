@extends('layouts.publico')

@section('titulo', 'Portal da transparência do arquivo')

@section('conteudo')
<article>
    <h1>Portal da transparência do arquivo</h1>
    <p class="resumo">
        Documentos do arquivo público publicados em resposta à Lei de Acesso à Informação (Lei 12.527/2011).
        Dados pessoais e de saúde aparecem tarjados, como “[tarjado: CPF]”, e cada versão foi revisada por um servidor antes de ser publicada.
    </p>

    <form method="get" action="{{ route('transparencia') }}" role="search" aria-label="Buscar no portal" class="busca-portal">
        <label for="q">Buscar por assunto ou número do processo</label>
        <input id="q" name="q" type="search" value="{{ $termo }}" maxlength="80">
        <button type="submit" class="botao">Buscar</button>
    </form>

    @if ($versoes->isEmpty())
        <p>Nenhum documento publicado{{ $termo !== '' ? ' para essa busca' : '' }}.</p>
    @else
        <div class="tabela-wrap">
            <table>
                <caption>Documentos publicados ({{ $versoes->total() }})</caption>
                <thead>
                    <tr><th scope="col">Processo</th><th scope="col">Assunto</th><th scope="col">Secretaria</th><th scope="col">Volume</th><th scope="col">Publicado em</th></tr>
                </thead>
                <tbody>
                    @foreach ($versoes as $v)
                        <tr>
                            <td><a href="{{ route('transparencia.mostrar', $v->id) }}">{{ $v->volume->dossie->numero ?? $v->volume->dossie->codigo }}</a></td>
                            <td>{{ $v->volume->dossie->assunto }}</td>
                            <td>{{ $v->volume->dossie->fundo?->nome_curto }}</td>
                            <td>{{ $v->volume->numero_volume }}</td>
                            <td>{{ $v->updated_at?->format('d/m/Y') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $versoes->links() }}
    @endif
    <p><a href="{{ route('termos-lai') }}">Prazos e base legal da LAI</a></p>
</article>
@endsection
