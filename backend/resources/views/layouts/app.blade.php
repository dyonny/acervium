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
            <img src="{{ asset('img/acervium-logomarca.png') }}" alt="Acervium" width="123" height="40">
        </a>
        @auth
            <div class="sessao">
                <span class="usuario">{{ auth()->user()->name }}</span>
                <span class="papel">{{ auth()->user()->perfil === 'plataforma' ? config('acervium.papel_plataforma') : config('acervium.perfis.'.auth()->user()->perfil.'.papel', auth()->user()->perfil) }}</span>
                <form method="post" action="{{ route('sair') }}">
                    @csrf
                    <button type="submit" class="botao secundario">Sair</button>
                </form>
            </div>
        @endauth
    </header>
    <div class="casca">
        @auth
            @php($itensMenu = \App\Support\Menu::para(auth()->user(), request()->path()))
            @if (count($itensMenu) > 0)
                <nav aria-label="Principal" class="navegacao">
                    <ul>
                        @foreach ($itensMenu as $item)
                            <li>
                                <a href="{{ $item['url'] }}"@if ($item['atual']) aria-current="page"@endif>{{ $item['rotulo'] }}</a>
                            </li>
                        @endforeach
                    </ul>
                </nav>
            @endif
        @endauth
        <main id="principal" tabindex="-1">
            @yield('conteudo')
        </main>
    </div>
    <footer class="rodape">
        <p>Acervium versão {{ config('acervium.versao') }} · <a href="{{ route('apresentacao') }}">Apresentação</a> · <a href="{{ route('privacidade') }}">Privacidade</a> · <a href="{{ route('termos-lai') }}">Termos da LAI</a></p>
        <p>Acervium © 2026 - Desenvolvido por WeZ | Agência Digital</p>
    </footer>
</body>
</html>
