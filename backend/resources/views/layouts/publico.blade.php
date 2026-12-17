<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('titulo', 'Acervium') — Acervium</title>
    <link rel="icon" href="{{ asset('img/favicon-32.png') }}" sizes="32x32">
    <link rel="stylesheet" href="@ativo('fonts/fontes.css')">
    <link rel="stylesheet" href="@ativo('css/tokens.css')">
    <link rel="stylesheet" href="@ativo('css/plataforma.css')">
    <link rel="stylesheet" href="@ativo('css/cookies.css')">
</head>
<body class="plt">
    <a class="pular" href="#principal">Ir para o conteúdo</a>
    @if (config('acervium.demonstracao'))
        <div class="plt-demo" role="note">Demonstração – dados fictícios</div>
    @endif
    <div class="plt-app">
        <aside class="plt-lateral" aria-label="Acervium">
            <a class="plt-marca" href="{{ route('apresentacao') }}">
                <img src="{{ asset('img/acervium-simbolo.png') }}" alt="" width="40" height="40">
                <span><b>Acervium</b><small>Acesso público</small></span>
            </a>
            <nav class="plt-nav" aria-label="Principal">
                <h2>Conheça</h2>
                <a href="{{ route('apresentacao') }}" @if (request()->routeIs('apresentacao')) aria-current="page" @endif>@include('plataforma._icone', ['i' => 'inicio']) Apresentação</a>
                <h2>Acesso à informação</h2>
                <a href="{{ route('transparencia') }}" @if (request()->routeIs('transparencia*')) aria-current="page" @endif>@include('plataforma._icone', ['i' => 'transparencia']) Portal da transparência</a>
                <a href="{{ route('termos-lai') }}" @if (request()->routeIs('termos-lai')) aria-current="page" @endif>@include('plataforma._icone', ['i' => 'lai']) Prazos da LAI</a>
                <a href="{{ route('privacidade') }}" @if (request()->routeIs('privacidade')) aria-current="page" @endif>@include('plataforma._icone', ['i' => 'privacidade']) Privacidade</a>
            </nav>
            <div class="pub-entrar">
                <p>Servidores da prefeitura e equipe da plataforma</p>
                <a class="btn btn-destaque" href="{{ route('entrar') }}">@include('plataforma._icone', ['i' => 'entrar']) Entrar</a>
            </div>
        </aside>
        <div class="plt-principal">
            <header class="plt-topo">
                <div>
                    @hasSection('migalhas')<p class="migalhas">@yield('migalhas')</p>@endif
                    @hasSection('cabecalho')
                        <h1>@yield('cabecalho')</h1>
                    @else
                        <h1>@yield('titulo', 'Acervium')</h1>
                    @endif
                </div>
                @hasSection('acoes')<div class="acoes">@yield('acoes')</div>@endif
            </header>
            <main id="principal" class="plt-conteudo" tabindex="-1">
                @yield('conteudo')
            </main>
            <footer class="plt-rodape">
                Acervium versão {{ config('acervium.versao') }} · <a href="{{ route('apresentacao') }}">Apresentação</a> · <a href="{{ route('privacidade') }}">Privacidade</a> · <a href="{{ route('termos-lai') }}">Termos da LAI</a>
                <br>Acervium © 2026 - Desenvolvido por WeZ | Agência Digital
            </footer>
        </div>
    </div>
    @include('site.partials.aviso-cookies')
    <script src="@ativo('js/cookies.js')" defer></script>
</body>
</html>
