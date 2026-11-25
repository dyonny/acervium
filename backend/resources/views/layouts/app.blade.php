<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('titulo', 'Acervium') — Acervium</title>
    <link rel="icon" href="{{ asset('img/favicon-32.png') }}" sizes="32x32">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
    <div class="faixa-demo" role="note">Demonstração – dados fictícios</div>
    <header class="topo">
        <a class="marca" href="{{ route('inicio') }}">
            <img src="{{ asset('img/acervium-logomarca.png') }}" alt="Acervium" width="160" height="48">
        </a>
        @auth
            <div class="sessao">
                <span class="usuario">{{ auth()->user()->name }}</span>
                <form method="post" action="{{ route('sair') }}">
                    @csrf
                    <button type="submit" class="botao secundario">Sair</button>
                </form>
            </div>
        @endauth
    </header>
    <main id="principal" tabindex="-1">
        @yield('conteudo')
    </main>
    <footer class="rodape">
        <p>Acervium · WeZ Agência Digital · Protótipo de teste</p>
    </footer>
</body>
</html>
