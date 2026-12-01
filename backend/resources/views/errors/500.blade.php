@extends('layouts.publico')

@section('titulo', 'Erro no sistema')

@section('cabecalho', 'Algo deu errado do nosso lado')

@section('conteudo')
<section class="cartao pub-leitura" aria-label="Detalhes do erro">
<div class="cartao-corpo">
    <p class="erro-codigo">Erro 500</p>
    <p>O erro já foi registrado. Tente de novo em alguns minutos. Se continuar, avise a equipe de suporte.</p>
    <p class="rodape-form"><a class="btn btn-primario" href="{{ url('/') }}">Tentar de novo</a></p>
</div>
</section>
@endsection
