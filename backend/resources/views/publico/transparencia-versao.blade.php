@extends('layouts.publico')

@section('titulo', 'Processo '.($versao->volume->dossie->numero ?? $versao->volume->dossie->codigo))

@section('conteudo')
<article>
    <p><a href="{{ route('transparencia') }}">← Voltar ao portal</a></p>
    <h1>Processo {{ $versao->volume->dossie->numero ?? $versao->volume->dossie->codigo }}, volume {{ $versao->volume->numero_volume }}</h1>
    <dl class="ficha">
        <dt>Assunto</dt><dd>{{ $versao->volume->dossie->assunto }}</dd>
        <dt>Secretaria</dt><dd>{{ $versao->volume->dossie->fundo?->nome }}</dd>
        <dt>Folhas</dt><dd>{{ $versao->volume->folha_inicial }} a {{ $versao->volume->folha_final }}</dd>
        <dt>Publicado em</dt><dd>{{ $versao->updated_at?->format('d/m/Y') }}</dd>
        <dt>Trechos tarjados</dt><dd>{{ array_sum(array_column($versao->ocorrencias ?? [], 'quantidade')) }}</dd>
        <dt>Impressão digital do texto (SHA-256)</dt><dd><code>{{ $versao->hash_texto }}</code></dd>
    </dl>
    <h2>Texto do documento</h2>
    <p class="ajuda">Texto reconhecido por OCR a partir do documento digitalizado e certificado. Pode conter erros de leitura.</p>
    <pre class="texto-tarjado" tabindex="0" aria-label="Texto do documento, com dados pessoais tarjados">{{ $versao->texto_tarjado }}</pre>
</article>
@endsection
