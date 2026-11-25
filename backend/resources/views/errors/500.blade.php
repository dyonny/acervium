@extends('layouts.publico')

@section('titulo', 'Erro no sistema')

@section('conteudo')
<section class="cartao" aria-labelledby="erro-titulo">
    <p class="nota">Erro 500</p>
    <h1 id="erro-titulo">Algo deu errado do nosso lado</h1>
    <p>O erro já foi registrado. Tente de novo em alguns minutos. Se continuar, avise a equipe de suporte.</p>
    <p class="acoes"><a class="botao" href="{{ url('/') }}">Tentar de novo</a></p>
</section>
@endsection
