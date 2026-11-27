@extends('layouts.plataforma')

@section('titulo', 'Novo cliente')
@section('cabecalho', 'Novo cliente')
@section('migalhas')<a href="{{ route('plataforma') }}">Painel</a> › Clientes@endsection

@section('conteudo')
<form method="post" action="{{ route('plataforma.clientes.salvar') }}" class="cartao">
    @csrf
    <div class="cartao-cab"><div><h2>Dados do cliente</h2><p>O cliente começa “em implantação”, com as 8 etapas criadas. Depois, cadastre o contrato, os contatos e os locais de armazenamento.</p></div></div>
    <div class="cartao-corpo">
        @include('plataforma._cadastro', ['orgao' => null])
        <div class="rodape-form"><button type="submit" class="btn btn-primario">Cadastrar cliente</button><a class="btn btn-secundario" href="{{ route('plataforma') }}">Cancelar</a></div>
    </div>
</form>
@endsection
