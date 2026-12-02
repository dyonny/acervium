@extends('layouts.app')

@section('titulo', 'Códigos de recuperação')

@section('conteudo')
<section class="usuarios" aria-labelledby="titulo-codigos">
    <h1 id="titulo-codigos">Códigos de recuperação</h1>
    <p class="entrada-aviso" role="status">Segundo fator ligado. Guarde estes códigos agora: eles aparecem só esta vez.</p>
    <p class="ajuda">Se perder o celular, use um destes códigos no lugar do código do aplicativo. Cada um vale uma vez.
        Guarde num lugar seguro (por exemplo, impresso no cofre do setor ou num gerenciador de senhas), longe do celular.</p>

    <ul class="codigos-recuperacao" aria-label="Códigos de recuperação">
        @foreach ($codigos as $codigo)
            <li class="mono">{{ $codigo }}</li>
        @endforeach
    </ul>

    <div class="acoes"><a class="botao" href="{{ route('inicio') }}">Já guardei, continuar</a></div>
</section>
@endsection
