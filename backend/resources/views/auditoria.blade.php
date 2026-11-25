@extends('layouts.app')

@section('titulo', 'Auditoria')

@section('conteudo')
<section class="auditoria" aria-labelledby="titulo-auditoria">
    <h1 id="titulo-auditoria">Auditoria</h1>
    <p class="ajuda">
        Registro de acessos e de consultas ao acervo, em ordem do mais recente para o mais antigo.
        Cada evento guarda a impressão digital do anterior, então qualquer alteração pode ser detectada
        com “Verificar integridade”. A trilha é somente leitura.
    </p>

    <form id="filtros-auditoria" class="filtros" role="search" aria-label="Filtrar a auditoria">
        <div class="campo">
            <label for="acao">Ação</label>
            <select id="acao" name="acao">
                <option value="">Todas as ações</option>
                @foreach ($acoes as $acao)
                    <option value="{{ $acao }}">{{ $acao }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="botao">Filtrar</button>
        <button type="button" id="verificar" class="botao secundario">Verificar integridade</button>
    </form>

    <p id="status" class="ajuda" role="status" aria-live="polite"></p>
    <button type="button" id="tentar" class="botao secundario" hidden>Tentar novamente</button>

    <div class="tabela-rolavel" id="area-tabela" aria-busy="false">
        <table class="tabela">
            <caption class="sr">Eventos da trilha de auditoria</caption>
            <thead>
                <tr>
                    <th scope="col">Quando</th>
                    <th scope="col">Quem</th>
                    <th scope="col">Ação</th>
                    <th scope="col">Alvo</th>
                    <th scope="col">IP</th>
                </tr>
            </thead>
            <tbody id="corpo"></tbody>
        </table>
    </div>

    <div class="paginacao" role="group" aria-label="Paginação da auditoria">
        <button type="button" id="anterior" class="botao secundario" disabled>Anterior</button>
        <span id="pagina" aria-live="polite">Página 1 de 1</span>
        <button type="button" id="proxima" class="botao secundario" disabled>Próxima</button>
    </div>
</section>
<script src="{{ asset('js/auditoria.js') }}" defer></script>
@endsection
