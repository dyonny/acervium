@extends('layouts.publico')

@section('titulo', 'Processo '.($versao->volume->dossie->numero ?? $versao->volume->dossie->codigo))
@section('migalhas')<a href="{{ route('transparencia') }}">Portal da transparência</a> › Documento publicado
@endsection
@section('cabecalho', 'Processo '.($versao->volume->dossie->numero ?? $versao->volume->dossie->codigo).', volume '.$versao->volume->numero_volume)
@section('acoes')<a class="btn btn-secundario" href="{{ route('transparencia') }}">@include('plataforma._icone', ['i' => 'voltar']) Voltar ao portal</a>@endsection

@section('conteudo')
<section class="cartao" aria-labelledby="ficha">
    <div class="cartao-cab"><h2 id="ficha">Ficha do documento</h2></div>
    <div class="cartao-corpo">
        <dl class="dl">
            <dt>Assunto</dt><dd>{{ $versao->volume->dossie->assunto }}</dd>
            <dt>Secretaria</dt><dd>{{ $versao->volume->dossie->fundo?->nome }}</dd>
            <dt>Folhas</dt><dd>{{ $versao->volume->folha_inicial }} a {{ $versao->volume->folha_final }}</dd>
            <dt>Publicado em</dt><dd>{{ $versao->updated_at?->format('d/m/Y') }}</dd>
            <dt>Trechos tarjados</dt><dd><span class="selo atencao">{{ array_sum(array_column($versao->ocorrencias ?? [], 'quantidade')) }}</span></dd>
            <dt>Impressão digital do texto (SHA-256)</dt><dd><code class="hash">{{ $versao->hash_texto }}</code></dd>
        </dl>
    </div>
</section>

<section class="cartao" aria-labelledby="texto">
    <div class="cartao-cab"><div><h2 id="texto">Texto do documento</h2><p>Texto reconhecido por OCR a partir do documento digitalizado e certificado. Pode conter erros de leitura.</p></div></div>
    <div class="cartao-corpo">
        <pre class="texto-tarjado" tabindex="0" aria-label="Texto do documento, com dados pessoais tarjados">{{ $versao->texto_tarjado }}</pre>
    </div>
</section>
@endsection
