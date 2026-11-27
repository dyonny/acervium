@extends('layouts.app')

@section('titulo', 'Gestão do contrato')

@section('conteudo')
<section class="gestao" aria-labelledby="titulo-gestao">
    <h1 id="titulo-gestao">Gestão do contrato</h1>
    <p class="ajuda">Prazos, medição mensal, produtividade, duplicatas e exportação do acervo. Tudo o que é feito aqui vai para a trilha de auditoria.</p>
    <p id="aviso" class="ajuda" role="status" aria-live="polite"></p>

    <section class="painel" aria-labelledby="t-alertas">
        <h2 id="t-alertas">Alertas de prazo</h2>
        <p class="ajuda">Prazo de guarda cumprido ou a vencer em 90 dias, pedidos LAI a 5 dias do prazo ou vencidos e originais não devolvidos. São atualizados todo dia às 6h.</p>
        <button type="button" id="gerar-alertas" class="botao secundario">Atualizar agora</button>
        <div class="tabela-rolavel">
            <table class="tabela">
                <caption class="sr">Alertas abertos</caption>
                <thead><tr><th scope="col">Tipo</th><th scope="col">Mensagem</th><th scope="col">Vence em</th></tr></thead>
                <tbody id="corpo-alertas"></tbody>
            </table>
        </div>
    </section>

    <section class="painel" aria-labelledby="t-medicao">
        <h2 id="t-medicao">Boletim de medição</h2>
        <p class="ajuda">Páginas certificadas no mês (verso em branco sem imagem não conta), por secretaria, lote e modo de separação.</p>
        <form id="form-medicao" class="filtros" aria-label="Competência do boletim">
            <div class="campo">
                <label for="competencia">Competência</label>
                <input id="competencia" name="competencia" type="month" value="{{ $competencia }}" required>
            </div>
            <button type="submit" class="botao">Gerar boletim</button>
            <a id="csv-medicao" class="botao secundario" href="{{ url('/api/gestao/medicao?formato=csv&competencia='.$competencia) }}">Baixar CSV</a>
        </form>
        <p id="total-medicao" class="ajuda"></p>
        <div class="tabela-rolavel">
            <table class="tabela">
                <caption class="sr">Páginas certificadas por secretaria</caption>
                <thead><tr><th scope="col">Secretaria</th><th scope="col">Volumes</th><th scope="col">Páginas</th></tr></thead>
                <tbody id="corpo-medicao"></tbody>
            </table>
        </div>
    </section>

    <section class="painel" aria-labelledby="t-produtividade">
        <h2 id="t-produtividade">Produtividade</h2>
        <form id="form-produtividade" class="filtros" aria-label="Período da produtividade">
            <div class="campo"><label for="de">De</label><input id="de" name="de" type="date" value="{{ $de }}" required></div>
            <div class="campo"><label for="ate">Até</label><input id="ate" name="ate" type="date" value="{{ $ate }}" required></div>
            <button type="submit" class="botao">Ver produtividade</button>
        </form>
        <div class="tabela-rolavel">
            <table class="tabela">
                <caption>Por operador</caption>
                <thead><tr><th scope="col">Operador</th><th scope="col">Lotes</th><th scope="col">Páginas</th><th scope="col">Horas</th><th scope="col">Páginas por hora</th><th scope="col">Volumes certificados</th></tr></thead>
                <tbody id="corpo-operador"></tbody>
            </table>
        </div>
        <div class="tabela-rolavel">
            <table class="tabela">
                <caption>Por estação</caption>
                <thead><tr><th scope="col">Estação</th><th scope="col">Lotes</th><th scope="col">Páginas</th><th scope="col">Horas</th><th scope="col">Páginas por hora</th><th scope="col">Volumes certificados</th></tr></thead>
                <tbody id="corpo-estacao"></tbody>
            </table>
        </div>
    </section>

    <section class="painel" aria-labelledby="t-estacoes">
        <h2 id="t-estacoes" tabindex="-1">Arquivos das estações</h2>
        <p class="ajuda">Arquivos que as estações de escaneamento enviaram e que ainda não foram ligados a um volume. Ao ligar, o arquivo segue para o OCR. Nada é sobrescrito.</p>
        <div class="tabela-rolavel">
            <table class="tabela">
                <caption class="sr">Arquivos recebidos sem volume</caption>
                <thead><tr><th scope="col">Estação</th><th scope="col">Lote</th><th scope="col">Arquivo</th><th scope="col">Páginas</th><th scope="col">Capturado em</th><th scope="col">Ligar ao volume</th></tr></thead>
                <tbody id="corpo-estacoes"></tbody>
            </table>
        </div>
    </section>

    <section class="painel" aria-labelledby="t-duplicatas">
        <h2 id="t-duplicatas">Duplicatas</h2>
        <p class="ajuda">Páginas parecidas pela imagem ou com o mesmo texto. O sistema só aponta; quem decide é a conferência, e nada é apagado.</p>
        <button type="button" id="procurar-duplicatas" class="botao secundario">Procurar duplicatas</button>
        <div class="tabela-rolavel">
            <table class="tabela">
                <caption class="sr">Pares de páginas possivelmente duplicadas</caption>
                <thead><tr><th scope="col">Página</th><th scope="col">Parecida com</th><th scope="col">Critério</th></tr></thead>
                <tbody id="corpo-duplicatas"></tbody>
            </table>
        </div>
    </section>

    <section class="painel" aria-labelledby="t-exportacao">
        <h2 id="t-exportacao">Exportação e devolução do acervo</h2>
        <p class="ajuda">Pacote BagIt com o PDF/A de cada volume e os metadados em JSON e XML, gravado no próprio servidor. A devolução gera também o relatório assinado que comprova a entrega.</p>
        <div class="acoes">
            <button type="button" class="botao" data-exportar="exportacao">Gerar exportação completa</button>
            <button type="button" class="botao secundario" data-exportar="devolucao">Gerar pacote de devolução</button>
        </div>
        <div class="tabela-rolavel">
            <table class="tabela">
                <caption class="sr">Pacotes gerados</caption>
                <thead><tr><th scope="col">Gerado em</th><th scope="col">Finalidade</th><th scope="col">Dossiês</th><th scope="col">Volumes</th><th scope="col">Hash do manifesto</th><th scope="col">Ações</th></tr></thead>
                <tbody id="corpo-pacotes"></tbody>
            </table>
        </div>
    </section>
</section>
<script src="{{ asset('js/gestao.js') }}" defer></script>
@endsection
