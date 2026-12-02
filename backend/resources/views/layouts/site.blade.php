<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Acervium | Digitalização e arquivo público municipal</title>
    <meta name="description" content="O Acervium digitaliza o acervo em papel da prefeitura, certifica cada página pelo Decreto 10.278/2020 e organiza tudo por secretaria, processo e volume, com busca no texto de cada página.">
    <link rel="canonical" href="https://acervium.com.br/">
    <meta name="theme-color" content="#000B48">

    {{-- Open Graph: prévia ao compartilhar o link (WhatsApp, LinkedIn, e-mail). --}}
    <meta property="og:type" content="website">
    <meta property="og:locale" content="pt_BR">
    <meta property="og:site_name" content="Acervium">
    <meta property="og:url" content="https://acervium.com.br/">
    <meta property="og:title" content="Acervium | O arquivo da prefeitura, encontrado em segundos">
    <meta property="og:description" content="Digitalização certificada pelo Decreto 10.278/2020, organização por secretaria, processo e volume, e busca no texto de cada página.">
    <meta property="og:image" content="https://acervium.com.br/img/acervium-og.png">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="Acervium: o arquivo da prefeitura, encontrado em segundos.">
    <meta name="twitter:card" content="summary_large_image">

    <link rel="icon" href="{{ asset('img/favicon-32.png') }}" sizes="32x32">
    <link rel="icon" href="{{ asset('img/favicon-64.png') }}" sizes="64x64">
    <link rel="apple-touch-icon" href="{{ asset('img/favicon-64.png') }}">
    <link rel="preload" href="{{ asset('fonts/atkinson-0665696bc4.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('fonts/fontes.css') }}">
    <link rel="stylesheet" href="{{ asset('css/tokens.css') }}">
    <link rel="stylesheet" href="{{ asset('css/site.css') }}">
    <link rel="stylesheet" href="{{ asset('css/cookies.css') }}">
</head>
<body>
<a class="skip" href="#conteudo">Pular para o conteúdo</a>

@include('site.partials.topo')

<main id="conteudo">
@yield('conteudo')
</main>

@include('site.partials.rodape')

@include('site.partials.aviso-cookies')

<script src="{{ asset('js/site.js') }}" defer></script>
<script src="{{ asset('js/cookies.js') }}" defer></script>
</body>
</html>
