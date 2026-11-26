@extends('layouts.app')

@section('titulo', 'Leitura de caixa')

@section('conteudo')
<section class="campo-caixa" aria-labelledby="titulo-campo">
    <h1 id="titulo-campo">Leitura de caixa</h1>
    <p class="ajuda">
        Aponte a câmera do celular para o QR da etiqueta da caixa ou digite o código impresso abaixo do QR.
        O sistema confere a assinatura do QR antes de mostrar a caixa.
    </p>

    <div class="leitor">
        <video id="camera" playsinline muted hidden aria-label="Imagem da câmera"></video>
        <button type="button" id="abrir-camera" class="botao">Ler QR com a câmera</button>
        <p id="sem-camera" class="ajuda" hidden>Este navegador não lê QR pela câmera. Digite o código.</p>
    </div>

    <form id="form-qr" class="filtros" aria-label="Consultar caixa pelo QR">
        <div class="campo">
            <label for="token">Código do QR</label>
            <input id="token" name="token" type="text" autocomplete="off" spellcheck="false" maxlength="600" required aria-describedby="token-ajuda">
            <p id="token-ajuda" class="ajuda">Começa com “acv1.”</p>
        </div>
        <button type="submit" class="botao">Consultar</button>
    </form>

    <p id="mensagem" class="ajuda" role="status" aria-live="polite"></p>

    <section id="caixa" class="detalhe" aria-labelledby="titulo-caixa" hidden>
        <h2 id="titulo-caixa" tabindex="-1">Caixa <span id="caixa-codigo"></span></h2>
        <dl>
            <dt>Endereço</dt><dd id="caixa-endereco"></dd>
            <dt>Secretaria</dt><dd id="caixa-secretaria"></dd>
            <dt>Situação</dt><dd id="caixa-situacao"></dd>
        </dl>
        <fieldset>
            <legend>Registrar movimentação</legend>
            <button type="button" class="botao secundario" data-mov="saida_para_digitalizacao">Saída para digitalização</button>
            <button type="button" class="botao secundario" data-mov="retorno_ao_arquivo">Retorno ao arquivo</button>
            <button type="button" class="botao secundario" data-mov="envio_para_avaliacao">Envio para avaliação</button>
        </fieldset>
        <h3>Últimas movimentações</h3>
        <ul id="caixa-movimentos"></ul>
    </section>
</section>
<script src="{{ asset('js/campo.js') }}" defer></script>
@endsection
