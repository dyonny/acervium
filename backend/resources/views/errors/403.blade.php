@extends('layouts.publico')

@section('titulo', 'Acesso não permitido')

@section('cabecalho', 'Você não tem acesso a esta área')

@section('conteudo')
<section class="cartao pub-leitura" aria-label="Detalhes do erro">
<div class="cartao-corpo">
    <p class="erro-codigo">Erro 403</p>
    <p>Seu perfil não permite abrir esta tela. Se precisar, fale com o administrador do sistema.</p>
    <p class="rodape-form"><a class="btn btn-primario" href="{{ url('/') }}">Voltar ao acervo</a></p>
</div>
</section>
@endsection
