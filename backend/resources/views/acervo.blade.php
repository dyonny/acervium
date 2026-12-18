@extends('layouts.app')

@section('titulo', 'Acervo')

@section('conteudo')
<section class="explorador acervo-ex" id="acervo" aria-labelledby="titulo-acervo">
    <div class="ex-cab">
        <div>
            <h1 id="titulo-acervo">Acervo</h1>
            <p class="ajuda ex-ajuda">Explore os volumes pelas pastas Secretaria › Série › Ano ou pelos filtros. Na lista, use as setas para navegar e Enter para abrir no leitor.</p>
        </div>
        <div class="acoes">
            @if (\App\Support\Menu::permite(auth()->user(), 'captura'))
                <a class="btn btn-secundario btn-sm" href="{{ route('digitalizacao') }}">Digitalizar</a>
            @endif
            <button type="button" class="btn btn-secundario btn-sm" id="ex-cheia" aria-pressed="false" hidden>Tela cheia</button>
        </div>
    </div>
    @include('_abas-acervo', ['aba' => 'documentos'])

    <div class="ex-visoes" role="group" aria-label="Visões salvas" id="ex-visoes"></div>
    <div class="ex-hist" id="ex-hist"></div>

    <div class="ex">
        <div class="ex-lado" id="ex-lado" aria-label="Pastas e filtros"></div>

        <section class="ex-res" aria-label="Resultados">
            <div class="ex-barra">
                <button type="button" class="btn btn-secundario btn-sm ex-mostrar-filtros" id="ex-filtros" aria-expanded="false" aria-controls="ex-lado">Filtros</button>
                <label for="ex-q" class="sr">Filtrar por título, código, interessado ou caixa</label>
                <input id="ex-q" type="search" placeholder="Filtrar por título, código, interessado ou caixa" autocomplete="off" maxlength="120">
                <label for="ex-ordem" class="sr">Ordenar</label>
                <select id="ex-ordem">
                    <option value="ano-desc">Mais recentes</option>
                    <option value="ano-asc">Mais antigos</option>
                    <option value="titulo-asc">Título (A–Z)</option>
                    <option value="titulo-desc">Título (Z–A)</option>
                    <option value="tipo-asc">Tipo (A–Z)</option>
                    <option value="pg-desc">Mais folhas</option>
                    <option value="pg-asc">Menos folhas</option>
                </select>
            </div>
            <div class="ex-migalhas" id="ex-migalhas" aria-live="polite"></div>
            <div class="ex-cabecalho" aria-hidden="true"><span></span><span>Título</span><span>Tipo</span><span class="num">Ano</span><span class="num">Folhas</span><span>Situação</span><span>Acesso</span></div>
            <div class="ex-lista" id="ex-lista" tabindex="0" role="listbox" aria-label="Volumes do acervo">
                <div class="ex-altura" id="ex-altura"><div id="ex-linhas"></div></div>
            </div>
            @if ($dados['cortado'])
                <p class="ajuda">Mostrando os {{ number_format($dados['limite'], 0, ',', '.') }} volumes mais recentes. Para chegar aos demais, use a aba Processos, que filtra no servidor.</p>
            @endif
        </section>

        <aside class="ex-previa cartao" id="ex-previa" aria-label="Prévia do volume" aria-live="polite"></aside>
    </div>

    <noscript><p class="ajuda">O explorador precisa de JavaScript. Use a aba Processos para ver a lista sem ele.</p></noscript>
    {{-- Secretarias do órgão (para o nome por extenso) e volumes que o perfil pode abrir. --}}
    <script type="application/json" id="acervo-dados">@json($dados + ['fundos' => $fundos], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE)</script>
</section>
<script src="@ativo('js/acervo.js')" defer></script>
@endsection
