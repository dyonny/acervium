<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Código do autenticador — Acervium</title>
    <link rel="icon" href="{{ asset('img/favicon-32.png') }}" sizes="32x32">
    <link rel="stylesheet" href="@ativo('css/entrar.css')">
</head>
<body class="entrada">
    @if (config('acervium.demonstracao'))
        <div class="faixa-demo" role="note">Demonstração – dados fictícios</div>
    @endif

    <main class="entrada-centro">
        <img class="entrada-logo" src="{{ asset('img/acervium-logomarca.png') }}" alt="Acervium" width="520" height="170">

        <section class="entrada-cartao" aria-labelledby="titulo-codigo">
            <h1 id="titulo-codigo">Código do autenticador</h1>
            <p class="entrada-ajuda">A sua conta tem segundo fator. Abra o aplicativo autenticador do seu celular e digite o código de 6 dígitos do Acervium.
                Perdeu o celular? Digite um dos seus códigos de recuperação.</p>

            <form method="post" action="{{ route('entrar.codigo') }}" novalidate>
                @csrf
                <div class="entrada-campo">
                    <label for="codigo">Código de 6 dígitos (ou código de recuperação)</label>
                    <input id="codigo" name="codigo" type="text" autocomplete="one-time-code"
                           required maxlength="20" autofocus
                           @error('codigo') aria-invalid="true" aria-describedby="erro-codigo" @enderror>
                </div>
                @error('codigo')
                    <p id="erro-codigo" class="entrada-erro" role="alert">{{ $message }}</p>
                @enderror
                <button type="submit" class="entrada-botao">Confirmar</button>
            </form>

            <p class="entrada-esqueci"><a href="{{ route('entrar') }}">Voltar ao login</a></p>
        </section>
    </main>
    <footer class="entrada-rodape">
        Acervium © 2026 - Desenvolvido por WeZ | Agência Digital
    </footer>
</body>
</html>
