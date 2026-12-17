<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Esqueci minha senha — Acervium</title>
    <link rel="icon" href="{{ asset('img/favicon-32.png') }}" sizes="32x32">
    <link rel="stylesheet" href="@ativo('css/entrar.css')">
</head>
<body class="entrada">
    @if (config('acervium.demonstracao'))
        <div class="faixa-demo" role="note">Demonstração – dados fictícios</div>
    @endif

    <main class="entrada-centro">
        <img class="entrada-logo" src="{{ asset('img/acervium-logomarca.png') }}" alt="Acervium — Sistema de Digitalização e Arquivo Público Municipal" width="430" height="140">

        <section class="entrada-cartao" aria-labelledby="titulo-senha">
            <h1 id="titulo-senha">Esqueci minha senha</h1>
            <p class="entrada-ajuda">Informe o e-mail institucional. Enviaremos um link para você criar uma nova senha.</p>

            @if (session('status'))
                <p class="entrada-aviso" role="status">{{ session('status') }}</p>
            @endif

            <form method="post" action="{{ route('password.email') }}" novalidate>
                @csrf

                <div class="entrada-campo">
                    <label for="email">E-mail institucional</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}"
                           autocomplete="username" required maxlength="190"
                           @error('email') aria-invalid="true" aria-describedby="erro-email" @enderror>
                </div>

                @error('email')
                    <p id="erro-email" class="entrada-erro" role="alert">{{ $message }}</p>
                @enderror

                <button type="submit" class="entrada-botao">Enviar link</button>
            </form>

            <p class="entrada-esqueci"><a href="{{ route('entrar') }}">Voltar para o login</a></p>
        </section>
    </main>

    <footer class="entrada-rodape">
        Acervium © 2026 - Desenvolvido por WeZ | Agência Digital
    </footer>
</body>
</html>
