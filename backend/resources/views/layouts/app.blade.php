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
    <link rel="stylesheet" href="@ativo('css/app.css')">
</head>
<body class="plt cli">
    <a class="pular" href="#principal">Ir para o conteúdo</a>
    @if (config('acervium.demonstracao'))
        <div class="plt-demo" role="note">Demonstração – dados fictícios</div>
    @endif
    @php($eu = auth()->user())
    @php($orgaoAtual = $eu?->orgao_id ? \App\Models\Orgao::query()->find($eu->orgao_id) : null)
    @php($emSuporte = \App\Support\AcessoSuporte::naRequisicao(request()))
    @if ($emSuporte)
        <div class="cli-suporte" role="status">
            <span>Você está no sistema de <b>{{ $orgaoAtual?->nome_curto ?: $orgaoAtual?->nome }}</b> como equipe da plataforma, com perfil de administrador. Tudo o que for feito fica na auditoria.</span>
            <form method="post" action="{{ route('plataforma.acesso.sair') }}" target="_top">@csrf<button type="submit">Voltar ao painel da plataforma</button></form>
        </div>
    @endif
    <div class="plt-app">
        <aside class="plt-lateral" aria-label="Acervium">
            <a class="plt-marca" href="{{ route('inicio') }}">
                <img src="{{ asset('img/acervium-simbolo.png') }}" alt="" width="40" height="40">
                <span><b>Acervium</b><small>{{ $orgaoAtual?->sigla ?? 'Acervo digital' }}</small></span>
            </a>
            @auth
                @php($itensMenu = \App\Support\Menu::para($eu, request()->path()))
                @php($icones = ['painel' => 'painel', 'acervo' => 'acervo', 'auditoria' => 'escudo', 'usuarios' => 'usuarios', 'meu_contrato' => 'contrato', 'plataforma' => 'painel', 'gestao' => 'grafico', 'lai' => 'lai', 'campo' => 'qr', 'prototipo' => 'prototipo', 'captura' => 'paginas', 'conferencia' => 'implantacao', 'estrutura' => 'acervo'])
                @if (count($itensMenu) > 0)
                    <nav aria-label="Principal" class="navegacao plt-nav">
                        <h2>Menu</h2>
                        @foreach ($itensMenu as $item)
                            <a href="{{ $item['url'] }}"@if ($item['atual']) aria-current="page"@endif>@include('plataforma._icone', ['i' => $icones[$item['chave']] ?? 'paginas']) {{ $item['rotulo'] }}</a>
                        @endforeach
                    </nav>
                @endif
                <div class="plt-usuario">
                    <span class="avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($eu->name, 0, 1)) }}</span>
                    <span><b>{{ \Illuminate\Support\Str::limit($eu->name, 22) }}</b><small>{{ $eu->perfil === 'plataforma' ? config('acervium.papel_plataforma') : config('acervium.perfis.'.$eu->perfil.'.papel', $eu->perfil) }}</small></span>
                    @unless ($emSuporte)<a class="plt-conta" href="{{ route('conta.seguranca') }}">Segurança da conta</a>@endunless
                    <form method="post" action="{{ route('sair') }}">@csrf<button type="submit" class="plt-sair">Sair</button></form>
                </div>
            @endauth
        </aside>
        <div class="plt-principal">
            <header class="plt-topo cli-topo">
                <div>
                    <p class="migalhas">Acervium · @yield('titulo', 'Acervo')</p>
                    <p class="cli-orgao">{{ $orgaoAtual?->nome ?? 'Acervium' }}</p>
                </div>
                @auth<button type="button" class="btn btn-secundario btn-sm cli-tela-cheia" data-tela-cheia aria-pressed="false" hidden>Tela cheia</button>@endauth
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
    <script src="@ativo('js/tela-cheia.js')" defer></script>
</body>
</html>
