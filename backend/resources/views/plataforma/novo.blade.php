@extends('layouts.app')

@section('titulo', 'Novo cliente')

@section('conteudo')
<section aria-labelledby="titulo-novo">
    <p><a href="{{ route('plataforma') }}">← Painel da plataforma</a></p>
    <h1 id="titulo-novo">Novo cliente</h1>
    <p class="ajuda">O cliente começa "em implantação", com as 8 etapas da implantação criadas. Depois, cadastre o contrato, os contatos e os locais de armazenamento.</p>
    @if ($errors->any())
        <div class="erro" role="alert"><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif
    <form method="post" action="{{ route('plataforma.clientes.salvar') }}" class="painel">
        @csrf
        @include('plataforma._cadastro', ['orgao' => null])
        <button type="submit" class="botao">Cadastrar cliente</button>
    </form>
</section>
@endsection
