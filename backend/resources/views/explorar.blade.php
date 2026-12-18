@extends('layouts.app')

@section('titulo', 'Acervo')

@section('conteudo')
<section class="explorador" aria-labelledby="titulo-acervo">
    <h1 id="titulo-acervo">Acervo</h1>
    @include('_abas-acervo', ['aba' => 'documentos'])
    <p class="ajuda" id="resumo" aria-live="polite">Carregando…</p>

    <form id="filtros" class="filtros" role="search" aria-label="Buscar documentos">
        <div class="campo">
            <label for="q">Título</label>
            <input id="q" name="q" type="search" maxlength="120" autocomplete="off">
        </div>
        <div class="campo">
            <label for="fundo">Secretaria</label>
            <select id="fundo" name="fundo">
                <option value="">Todas</option>
                @foreach ($fundos as $fundo)
                    <option value="{{ $fundo->sigla }}">{{ $fundo->nome_curto }}</option>
                @endforeach
            </select>
        </div>
        <div class="campo">
            <label for="nivel">Acesso</label>
            <select id="nivel" name="nivel">
                <option value="">Todos</option>
                <option value="publico">Público</option>
                <option value="restrito">Restrito</option>
                <option value="sigiloso">Sigiloso</option>
            </select>
        </div>
        <button type="submit" class="botao">Buscar</button>
    </form>

    <div class="colunas">
        <div>
            <table class="tabela">
                <caption class="sr">Documentos encontrados</caption>
                <thead>
                    <tr><th scope="col">Código</th><th scope="col">Título</th><th scope="col">Ano</th><th scope="col">Acesso</th></tr>
                </thead>
                <tbody id="resultados"></tbody>
            </table>
            <nav class="paginacao" aria-label="Páginas">
                <button type="button" class="botao secundario" id="anterior">Anterior</button>
                <span id="pagina" aria-live="polite"></span>
                <button type="button" class="botao secundario" id="proxima">Próxima</button>
            </nav>
        </div>

        <aside class="detalhe" aria-labelledby="titulo-detalhe">
            <h2 id="titulo-detalhe">Detalhe</h2>
            <p id="detalhe-vazio" class="ajuda">Escolha um documento na lista.</p>
            <dl id="detalhe-campos" hidden></dl>
        </aside>
    </div>

    <p class="ajuda" id="mensagem" role="status"></p>
</section>

<script src="@ativo('js/explorar.js')" defer></script>
@endsection
