<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Criar nova senha — Acervium</title>
    <link rel="icon" href="{{ asset('img/favicon-32.png') }}" sizes="32x32">
    <link rel="stylesheet" href="@ativo('css/entrar.css')">
</head>
<body class="entrada">
    @if (config('acervium.demonstracao'))
        <div class="faixa-demo" role="note">Demonstração – dados fictícios</div>
    @endif

    <main class="entrada-centro">
        <img class="entrada-logo" src="{{ asset('img/acervium-logomarca.png') }}" alt="Acervium — Sistema de Digitalização e Arquivo Público Municipal" width="430" height="140">

        <section class="entrada-cartao" aria-labelledby="titulo-nova-senha">
            <h1 id="titulo-nova-senha">Criar nova senha</h1>
            <p class="entrada-ajuda">A senha precisa ter pelo menos 10 caracteres, com letras e números.</p>

            <form method="post" action="{{ route('password.update') }}" novalidate>
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">

                <div class="entrada-campo">
                    <label for="email">E-mail institucional</label>
                    <input id="email" name="email" type="email" value="{{ old('email', $email) }}"
                           autocomplete="username" required maxlength="190" readonly>
                </div>

                <div class="entrada-campo">
                    <label for="password">Nova senha</label>
                    <input id="password" name="password" type="password"
                           autocomplete="new-password" required minlength="10" maxlength="200"
                           @error('password') aria-invalid="true" aria-describedby="erro-senha" @enderror>
                </div>

                <div class="entrada-campo">
                    <label for="password_confirmation">Repita a nova senha</label>
                    <input id="password_confirmation" name="password_confirmation" type="password"
                           autocomplete="new-password" required minlength="10" maxlength="200">
                </div>

                @error('password')
                    <p id="erro-senha" class="entrada-erro" role="alert">{{ $message }}</p>
                @enderror
                @error('email')
                    <p class="entrada-erro" role="alert">{{ $message }}</p>
                @enderror

                <button type="submit" class="entrada-botao">Salvar senha</button>
            </form>
        </section>
    </main>

    <footer class="entrada-rodape">
        Acervium © 2026 - Desenvolvido por WeZ | Agência Digital
    </footer>
</body>
</html>
