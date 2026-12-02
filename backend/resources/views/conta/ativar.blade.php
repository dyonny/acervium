@extends('layouts.app')

@section('titulo', 'Ligar o segundo fator')

@section('conteudo')
<section class="usuarios" aria-labelledby="titulo-ativar">
    <h1 id="titulo-ativar">Ligar o segundo fator</h1>
    @if ($obrigatorio)
        <p class="entrada-aviso" role="status">O seu perfil exige o segundo fator. Cadastre o aplicativo autenticador para continuar usando o sistema.</p>
    @endif

    <ol class="passos-autenticador">
        <li>Instale no celular um aplicativo autenticador (Google Authenticator, Microsoft Authenticator, Authy ou outro).</li>
        <li>No aplicativo, escolha adicionar conta e leia este QR com a câmera:
            <img class="qr-autenticador" src="{{ $qr }}" alt="QR para cadastrar o Acervium no aplicativo autenticador" width="220" height="220">
            Sem câmera? Digite esta chave no aplicativo: <code class="mono" id="chave-autenticador">{{ $segredo }}</code>
        </li>
        <li>Digite abaixo o código de 6 dígitos que o aplicativo mostra para o Acervium.</li>
    </ol>

    <form method="post" action="{{ route('conta.seguranca.confirmar') }}" novalidate>
        @csrf
        <div class="campo">
            <label for="codigo">Código de 6 dígitos</label>
            <input id="codigo" name="codigo" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required autofocus
                   @error('codigo') aria-invalid="true" aria-describedby="erro-codigo" @enderror>
            @error('codigo')<p id="erro-codigo" class="erro" role="alert">{{ $message }}</p>@enderror
        </div>
        <div class="acoes">
            <button type="submit" class="botao">Confirmar e ligar</button>
            @unless ($obrigatorio)<a href="{{ route('conta.seguranca') }}">Cancelar</a>@endunless
        </div>
    </form>
</section>
@endsection
