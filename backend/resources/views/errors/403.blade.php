@extends('layouts.publico')

@section('titulo', 'Acesso não permitido')

@section('conteudo')
<section class="cartao" aria-labelledby="erro-titulo">
    <p class="nota">Erro 403</p>
    <h1 id="erro-titulo">Você não tem acesso a esta área</h1>
    <p>Seu perfil não permite abrir esta tela. Se precisar, fale com o administrador do sistema.</p>
    <p class="acoes"><a class="botao" href="{{ url('/') }}">Voltar ao acervo</a></p>
</section>
@endsection
