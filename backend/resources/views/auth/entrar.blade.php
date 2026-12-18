<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Entrar — Acervium</title>
    <link rel="icon" href="{{ asset('img/favicon-32.png') }}" sizes="32x32">
    <link rel="stylesheet" href="@ativo('css/entrar.css')">
    <script src="@ativo('js/mostrar-senha.js')" defer></script>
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
                    <div class="entrada-senha">
                        <input id="password" name="password" type="password"
                               autocomplete="current-password" required maxlength="200"
                               @error('email') aria-invalid="true" aria-describedby="erro-email" @enderror>
                        {{-- Olho de mostrar a senha: fica escondido até o js/mostrar-senha.js carregar (sem JS, campo normal). --}}
                        <button type="button" class="entrada-olho" data-mostrar-senha="password" aria-controls="password"
                                aria-pressed="false" aria-label="Mostrar senha" title="Mostrar senha" hidden>
                            <svg class="olho-aberto" viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" focusable="false"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><circle cx="12" cy="12" r="3.2" fill="none" stroke="currentColor" stroke-width="1.8"/></svg>
                            <svg class="olho-fechado" viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" focusable="false"><path d="M3 3l18 18M10.6 5.1A9.9 9.9 0 0 1 12 5c6.4 0 10 7 10 7a17 17 0 0 1-3.2 4.1M6.6 6.6C3.7 8.4 2 12 2 12s3.6 7 10 7c1.9 0 3.5-.6 4.9-1.4M9.9 9.9a3.2 3.2 0 0 0 4.2 4.2" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </button>
                    </div>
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
