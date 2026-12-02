@extends('layouts.app')

@section('titulo', 'Segurança da conta')

@section('conteudo')
<section class="usuarios" aria-labelledby="titulo-seguranca">
    <h1 id="titulo-seguranca">Segurança da conta</h1>
    @if (session('status'))
        <p class="entrada-aviso" role="status">{{ session('status') }}</p>
    @endif

    <h2>Segundo fator (aplicativo autenticador)</h2>
    @if ($ativo)
        <p class="ajuda"><strong>Ligado.</strong> Ao entrar, além da senha, você digita o código de 6 dígitos do aplicativo.
            Restam <strong>{{ $restantes }}</strong> código(s) de recuperação para usar se perder o celular.</p>

        <form method="post" action="{{ route('conta.seguranca.novos_codigos') }}" novalidate>
            @csrf
            <div class="campo">
                <label for="codigo-novos">Código do aplicativo, para gerar novos códigos de recuperação</label>
                <input id="codigo-novos" name="codigo" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required
                       @error('codigo') aria-invalid="true" aria-describedby="erro-codigo" @enderror>
                @error('codigo')<p id="erro-codigo" class="erro" role="alert">{{ $message }}</p>@enderror
            </div>
            <div class="acoes"><button type="submit" class="botao">Gerar novos códigos de recuperação</button></div>
        </form>

        @if ($obrigatorio)
            <p class="ajuda">O seu perfil exige o segundo fator: ele não pode ser desligado. Se trocar de celular, peça ao administrador
                para redefinir o seu autenticador.</p>
        @else
            <form method="post" action="{{ route('conta.seguranca.desativar') }}" novalidate>
                @csrf
                <div class="campo">
                    <label for="codigo-desligar">Código do aplicativo, para desligar o segundo fator</label>
                    <input id="codigo-desligar" name="codigo" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required>
                </div>
                <div class="acoes"><button type="submit" class="botao secundario">Desligar o segundo fator</button></div>
            </form>
        @endif
    @else
        <p class="ajuda"><strong>Desligado.</strong> Com o segundo fator, quem descobrir a sua senha não entra sem o seu celular.
            Você vai precisar de um aplicativo autenticador (Google Authenticator, Microsoft Authenticator, Authy ou outro).</p>
        <div class="acoes"><a class="botao" href="{{ route('conta.seguranca.ativar') }}">Ligar o segundo fator</a></div>
    @endif
</section>
@endsection
