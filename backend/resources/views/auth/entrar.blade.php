@extends('layouts.app')

@section('titulo', 'Entrar')

@section('conteudo')
<section class="cartao entrada" aria-labelledby="titulo-entrada">
    <h1 id="titulo-entrada">Entrar no acervo</h1>
    <p class="ajuda">Use o seu e-mail institucional e a senha do seu perfil.</p>

    <form method="post" action="{{ route('entrar') }}" novalidate>
        @csrf

        <div class="campo">
            <label for="email">E-mail</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}"
                   autocomplete="username" required maxlength="190"
                   @error('email') aria-invalid="true" aria-describedby="erro-email" @enderror>
        </div>

        <div class="campo">
            <label for="password">Senha</label>
            <input id="password" name="password" type="password"
                   autocomplete="current-password" required maxlength="200"
                   @error('email') aria-invalid="true" aria-describedby="erro-email" @enderror>
        </div>

        @error('email')
            <p id="erro-email" class="erro" role="alert">{{ $message }}</p>
        @enderror

        <button type="submit" class="botao">Entrar</button>
    </form>
</section>
@endsection
