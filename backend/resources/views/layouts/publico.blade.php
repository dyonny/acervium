<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('titulo', 'Acervium') — Acervium</title>
    <link rel="icon" href="{{ asset('img/favicon-32.png') }}" sizes="32x32">
    <link rel="stylesheet" href="{{ asset('css/publico.css') }}">
</head>
<body>
    <div class="faixa-demo" role="note">Demonstração – dados fictícios</div>
    <header class="cabecalho">
        <a class="marca" href="{{ route('apresentacao') }}">
            <img src="{{ asset('img/acervium-logomarca.png') }}" alt="Acervium" width="123" height="40">
        </a>
        <nav class="navegacao-topo" aria-label="Principal">
            <a href="{{ route('apresentacao') }}">Apresentação</a>
            <a href="{{ route('transparencia') }}">Portal da transparência</a>
            <a href="{{ route('termos-lai') }}">Prazos da LAI</a>
            <a class="botao" href="{{ route('entrar') }}">Entrar</a>
        </nav>
    </header>
    <main id="principal" class="conteudo-publico" tabindex="-1">
        @yield('conteudo')
    </main>
    <footer class="rodape-publico">
        <p>Acervium versão {{ config('acervium.versao') }} · <a href="{{ route('apresentacao') }}">Apresentação</a> · <a href="{{ route('privacidade') }}">Privacidade</a> · <a href="{{ route('termos-lai') }}">Termos da LAI</a></p>
        <p>Acervium © 2026 - Desenvolvido por WeZ | Agência Digital</p>
    </footer>
</body>
</html>
