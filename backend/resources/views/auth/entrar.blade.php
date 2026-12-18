<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Entrar — Acervium</title>
    <link rel="icon" href="{{ asset('img/favicon-32.png') }}" sizes="32x32">
    <link rel="stylesheet" href="@ativo('css/entrar.css')">
</head>
<body class="entrada">
    @if (config('acervium.demonstracao'))
        <div class="faixa-demo" role="note">Demonstração – dados fictícios</div>
    @endif

    <main class="entrada-centro">
        {{-- A logomarca leva de volta ao site (página inicial pública). --}}
        <a class="entrada-logo-link" href="{{ route('inicio') }}">
            <img class="entrada-logo" src="{{ asset('img/acervium-logomarca.png') }}" alt="Acervium: voltar à página inicial" width="520" height="170">
        </a>

        <section class="entrada-cartao" aria-labelledby="titulo-entrada">
            <h1 id="titulo-entrada">Entrar no acervo</h1>
            @if (! empty($clienteDoEndereco))
                <p class="entrada-orgao">{{ $clienteDoEndereco->nome_curto ?: $clienteDoEndereco->nome }}</p>
            @endif
            <p class="entrada-ajuda">Use o seu e-mail institucional e a senha do seu perfil.</p>
            @if (session('status'))
                <p class="entrada-aviso" role="status">{{ session('status') }}</p>
            @endif
            @if (request('motivo') === 'sessao')
                <p class="entrada-aviso" role="status">Sua sessão expirou ou você ainda não entrou. Entre para continuar.</p>
            @endif

            <form method="post" action="{{ route('entrar') }}" novalidate>
                @csrf

                <div class="entrada-campo">
                    <label for="email">E-mail institucional</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}"
                           autocomplete="username" required maxlength="190"
                           @error('email') aria-invalid="true" aria-describedby="erro-email" @enderror>
                </div>

                <div class="entrada-campo">
                    <label for="password">Senha</label>
                    <input id="password" name="password" type="password"
                           autocomplete="current-password" required maxlength="200"
                           @error('email') aria-invalid="true" aria-describedby="erro-email" @enderror>
                </div>

                @error('email')
                    <p id="erro-email" class="entrada-erro" role="alert">{{ $message }}</p>
                @enderror

                <button type="submit" class="entrada-botao">Entrar</button>
            </form>

            <p class="entrada-esqueci"><a href="{{ route('password.request') }}">Esqueci minha senha</a></p>
        </section>

        <p class="entrada-links">
            <a href="{{ route('apresentacao') }}">Apresentação</a> ·
            <a href="{{ route('privacidade') }}">Privacidade</a> ·
            <a href="{{ route('termos-lai') }}">Termos da LAI</a>
        </p>
    </main>
    <footer class="entrada-rodape">
        Acervium © 2026 - Desenvolvido por WeZ | Agência Digital
    </footer>
</body>
</html>
