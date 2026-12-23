@extends('layouts.publico')

@section('titulo', 'Conferir assinatura')
@section('migalhas', 'Acervium · Conferência de assinatura')
@section('cabecalho', $assinatura->cancelada() ? 'Assinatura cancelada' : 'Assinatura válida')

@section('conteudo')
@if ($assinatura->cancelada())
    <p class="aviso erro" role="alert">Esta assinatura foi cancelada em {{ $assinatura->cancelada_em->format('d/m/Y') }} às {{ $assinatura->cancelada_em->format('H:i') }}. Motivo: {{ $assinatura->motivo_cancelamento }}</p>
@endif
<section class="cartao" aria-labelledby="ficha">
    <div class="cartao-cab"><div><h2 id="ficha">Documento assinado</h2><p>{{ $assinatura->cancelada() ? 'Esta assinatura está registrada no Acervium, mas foi cancelada e não vale mais.' : 'Esta assinatura está registrada no Acervium.' }} Confira se os dados abaixo batem com a folha de assinaturas do PDF que você recebeu.</p></div></div>
    <div class="cartao-corpo">
        <dl class="dl">
            <dt>Documento</dt><dd>{{ $documento }}</dd>
            @if ($orgao !== '')<dt>Órgão</dt><dd>{{ $orgao }}</dd>@endif
            <dt>Código da assinatura</dt><dd><code class="hash">{{ $assinatura->codigo }}</code></dd>
            <dt>Hash SHA-256 deste PDF assinado</dt><dd><code class="hash">{{ $assinatura->hash_pdf }}</code></dd>
            <dt>Hash SHA-256 do PDF certificado (o original, sem a folha e sem os carimbos)</dt><dd><code class="hash">{{ $assinatura->hash_base }}</code></dd>
            <dt>Plataforma</dt><dd>{{ \App\Servicos\Assinatura\AssinaturaToque::plataforma() }}</dd>
        </dl>
    </div>
</section>

<section class="cartao" aria-labelledby="quem">
    <div class="cartao-cab"><div><h2 id="quem">Assinaturas nesta versão</h2><p>Assinatura eletrônica por toque, com confirmação de senha (Lei 14.063/2020).</p></div></div>
    <ul class="alertas">
        @foreach ($nestePdf as $a)
            <li><span><b>{{ $a->nome }}</b> · {{ $a->papel }} · assinado em {{ $a->assinado_em->format('d/m/Y') }} às {{ $a->assinado_em->format('H:i') }}{{ $a->cancelada() ? ' · CANCELADA em '.$a->cancelada_em->format('d/m/Y').' às '.$a->cancelada_em->format('H:i') : '' }}</span></li>
        @endforeach
    </ul>
    @if ($depois > 0)
        <div class="cartao-corpo"><p>Depois desta versão, o documento recebeu mais {{ $depois }} {{ $depois === 1 ? 'assinatura' : 'assinaturas' }}, numa versão assinada mais nova.</p></div>
    @endif
</section>
@endsection
