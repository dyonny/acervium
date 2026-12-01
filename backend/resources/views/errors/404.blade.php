@extends('layouts.publico')

@section('titulo', 'Página não encontrada')

@section('cabecalho', 'Página não encontrada')

@section('conteudo')
<section class="cartao pub-leitura" aria-label="Detalhes do erro">
<div class="cartao-corpo">
    <p class="erro-codigo">Erro 404</p>
    <p>O endereço que você abriu não existe ou foi movido.</p>
    <p class="rodape-form"><a class="btn btn-primario" href="{{ route('apresentacao') }}">Voltar ao início</a></p>
</div>
</section>
@endsection
