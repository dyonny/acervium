@extends('layouts.publico')

@section('titulo', 'Sessão expirada')

@section('conteudo')
<section class="cartao" aria-labelledby="erro-titulo">
    <p class="nota">Sessão expirada</p>
    <h1 id="erro-titulo">Sua sessão expirou</h1>
    <p>Por segurança, o formulário não foi enviado. Entre de novo e tente outra vez.</p>
    <p class="acoes"><a class="botao" href="{{ route('entrar') }}">Entrar de novo</a></p>
</section>
@endsection
