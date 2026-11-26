@extends('layouts.app')

@section('titulo', 'Pedidos LAI')

@section('conteudo')
<section class="lai" aria-labelledby="titulo-lai">
    <h1 id="titulo-lai">Pedidos de acesso à informação</h1>
    <p class="ajuda">
        Prazo de 20 dias a partir do recebimento, prorrogável uma vez por mais 10 com justificativa (Lei 12.527/2011, art. 11).
        Negativa ou acesso parcial exige fundamentação.
    </p>
    <p id="aviso" class="ajuda" role="status" aria-live="polite"></p>

    <section class="cartao" aria-labelledby="t-pedidos">
        <h2 id="t-pedidos">Pedidos</h2>
        <div class="tabela-rolavel">
            <table class="tabela">
                <caption class="sr">Pedidos LAI, abertos primeiro</caption>
                <thead><tr><th scope="col">Protocolo</th><th scope="col">Solicitante</th><th scope="col">Recebido</th><th scope="col">Prazo</th><th scope="col">Situação</th><th scope="col">Ações</th></tr></thead>
                <tbody id="corpo-pedidos"></tbody>
            </table>
        </div>
    </section>

    <section class="cartao" id="painel-acao" aria-labelledby="t-acao" hidden>
        <h2 id="t-acao" tabindex="-1"></h2>
        <form id="form-prorrogar" hidden>
            <div class="campo">
                <label for="motivo">Justificativa da prorrogação <span aria-hidden="true">*</span></label>
                <textarea id="motivo" rows="3" maxlength="255" required></textarea>
            </div>
            <button type="submit" class="botao">Prorrogar por 10 dias</button>
            <button type="button" class="botao secundario" data-fechar>Cancelar</button>
        </form>
        <form id="form-responder" hidden>
            <div class="campo">
                <label for="situacao">Resultado</label>
                <select id="situacao">
                    <option value="respondido">Respondido (acesso concedido)</option>
                    <option value="parcial">Acesso parcial</option>
                    <option value="negado">Negado</option>
                </select>
            </div>
            <div class="campo">
                <label for="resposta">Resposta ao solicitante <span aria-hidden="true">*</span></label>
                <textarea id="resposta" rows="5" maxlength="10000" required aria-describedby="resposta-ajuda"></textarea>
                <p id="resposta-ajuda" class="ajuda">Para negativa ou acesso parcial, cite a base legal (por exemplo, art. 31 para informação pessoal).</p>
            </div>
            <div class="campo">
                <label for="dossie">Processo relacionado (opcional)</label>
                <input id="dossie" type="text" maxlength="30" autocomplete="off" placeholder="PA-0000-0000">
            </div>
            <button type="submit" class="botao">Registrar resposta</button>
            <button type="button" class="botao secundario" data-fechar>Cancelar</button>
        </form>
    </section>

    <section class="cartao" aria-labelledby="t-novo">
        <h2 id="t-novo">Registrar pedido</h2>
        <form id="form-novo">
            <div class="campo">
                <label for="solicitante">Solicitante <span aria-hidden="true">*</span></label>
                <input id="solicitante" type="text" maxlength="180" required autocomplete="off">
            </div>
            <div class="campo">
                <label for="descricao">O que foi pedido <span aria-hidden="true">*</span></label>
                <textarea id="descricao" rows="3" maxlength="5000" required></textarea>
            </div>
            <div class="campo">
                <label for="recebido">Recebido em</label>
                <input id="recebido" type="date" value="{{ $hoje }}" max="{{ $hoje }}">
            </div>
            <div class="campo">
                <label for="protocolo">Protocolo (opcional; gerado se ficar em branco)</label>
                <input id="protocolo" type="text" maxlength="30" autocomplete="off">
            </div>
            <p class="ajuda"><span aria-hidden="true">*</span> Campo obrigatório.</p>
            <button type="submit" class="botao">Registrar pedido</button>
        </form>
    </section>
</section>
<script src="{{ asset('js/lai.js') }}" defer></script>
@endsection
