{{-- Abas do Acervo, como no protótipo: Documentos (explorador dos volumes) e Processos (dossiês). --}}
<nav class="abas-acervo" aria-label="O que ver no acervo">
    <a href="{{ route('inicio') }}" @if ($aba === 'documentos') aria-current="page"@endif>Documentos</a>
    <a href="{{ route('acervo.processos') }}" @if ($aba === 'processos') aria-current="page"@endif>Processos</a>
</nav>
