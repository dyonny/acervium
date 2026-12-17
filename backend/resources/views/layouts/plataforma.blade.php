<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('titulo', 'Plataforma') — Acervium</title>
    <link rel="icon" href="{{ asset('img/favicon-32.png') }}" sizes="32x32">
    <link rel="stylesheet" href="@ativo('fonts/fontes.css')">
    <link rel="stylesheet" href="@ativo('css/tokens.css')">
    <link rel="stylesheet" href="@ativo('css/plataforma.css')">
</head>
<body class="plt">
    <a class="pular" href="#conteudo">Ir para o conteúdo</a>
    @if (config('acervium.demonstracao'))
        <div class="plt-demo" role="note">Demonstração – dados fictícios</div>
    @endif
    <div class="plt-app">
        <aside class="plt-lateral" aria-label="Plataforma Acervium">
            <a class="plt-marca" href="{{ route('plataforma') }}">
                <img src="{{ asset('img/acervium-simbolo.png') }}" alt="" width="40" height="40">
                <span><b>Acervium</b><small>Plataforma</small></span>
            </a>
            <nav class="plt-nav" aria-label="Menu da plataforma">
                <h2>Visão geral</h2>
                <a href="{{ route('plataforma') }}" @if (request()->routeIs('plataforma')) aria-current="page" @endif>@include('plataforma._icone', ['i' => 'painel']) Painel</a>
                <h2>Clientes</h2>
                <a href="{{ route('plataforma') }}#clientes" @if (request()->routeIs('plataforma.cliente*')) aria-current="page" @endif>@include('plataforma._icone', ['i' => 'clientes']) Clientes</a>
                <a href="{{ route('plataforma.novo') }}" @if (request()->routeIs('plataforma.novo')) aria-current="page" @endif>@include('plataforma._icone', ['i' => 'mais']) Novo cliente</a>
                <h2>Site</h2>
                <a href="{{ route('plataforma.propostas') }}" @if (request()->routeIs('plataforma.propostas')) aria-current="page" @endif>@include('plataforma._icone', ['i' => 'propostas']) Pedidos de proposta</a>
            </nav>
            @auth
                <div class="plt-usuario">
                    <span class="avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
                    <span><b>{{ \Illuminate\Support\Str::limit(auth()->user()->name, 22) }}</b><small>{{ config('acervium.papel_plataforma') }}</small></span>
                    <form method="post" action="{{ route('sair') }}">@csrf<button type="submit" class="plt-sair">Sair</button></form>
                </div>
            @endauth
        </aside>
        <div class="plt-principal">
            <header class="plt-topo">
                <div>
                    @hasSection('migalhas')<p class="migalhas">@yield('migalhas')</p>@endif
                    <h1>@yield('cabecalho')</h1>
                </div>
                @hasSection('acoes')<div class="acoes">@yield('acoes')</div>@endif
            </header>
            <main id="conteudo" class="plt-conteudo" tabindex="-1">
                @if (session('status'))
                    <p class="aviso ok" role="status">{{ session('status') }}</p>
                @endif
                @if ($errors->any())
                    <div class="aviso erro" role="alert"><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
                @endif
                @yield('conteudo')
            </main>
            <footer class="plt-rodape">Acervium versão {{ config('acervium.versao') }} · Painel da plataforma · Este painel mostra números e configuração, nunca o conteúdo dos documentos dos clientes.</footer>
        </div>
    </div>
</body>
</html>
