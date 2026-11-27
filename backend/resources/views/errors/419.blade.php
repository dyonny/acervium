@extends('layouts.publico')

@section('titulo', 'Sessão expirada')

@section('cabecalho', 'Sua sessão expirou')

@section('conteudo')
<section class="cartao pub-leitura" aria-label="Detalhes do erro">
<div class="cartao-corpo">
    <p class="erro-codigo">Sessão expirada</p>
    <p>Por segurança, o formulário não foi enviado. Entre de novo e tente outra vez.</p>
    <p class="rodape-form"><a class="btn btn-primario" href="{{ route('entrar') }}">Entrar de novo</a></p>
</div>
</section>
@endsection
