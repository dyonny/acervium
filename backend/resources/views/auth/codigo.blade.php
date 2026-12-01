<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Código do autenticador — Acervium</title>
    <link rel="icon" href="{{ asset('img/favicon-32.png') }}" sizes="32x32">
    <link rel="stylesheet" href="{{ asset('css/entrar.css') }}">
</head>
<body class="entrada">
    <div class="faixa-demo" role="note">Demonstração – dados fictícios</div>

    <main class="entrada-centro">
        <img class="entrada-logo" src="{{ asset('img/acervium-logomarca.png') }}" alt="Acervium" width="520" height="170">

        <section class="entrada-cartao" aria-labelledby="titulo-codigo">
            <h1 id="titulo-codigo">Código do autenticador</h1>
            <p class="entrada-ajuda">O painel da plataforma pede um segundo fator. Abra o aplicativo autenticador do seu celular e digite o código de 6 dígitos do Acervium.</p>

            <form method="post" action="{{ route('entrar.codigo') }}" novalidate>
                @csrf
                <div class="entrada-campo">
                    <label for="codigo">Código de 6 dígitos</label>
                    <input id="codigo" name="codigo" type="text" inputmode="numeric" pattern="[0-9]*" autocomplete="one-time-code"
                           required maxlength="6" autofocus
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
