@extends('layouts.publico')

@section('titulo', 'Página não encontrada')

@section('conteudo')
<section class="cartao" aria-labelledby="erro-titulo">
    <p class="nota">Erro 404</p>
    <h1 id="erro-titulo">Página não encontrada</h1>
    <p>O endereço que você abriu não existe ou foi movido.</p>
    <p class="acoes"><a class="botao" href="{{ route('apresentacao') }}">Voltar ao início</a></p>
</section>
@endsection
