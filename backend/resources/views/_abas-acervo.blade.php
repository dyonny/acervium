{{-- Abas do Acervo, como no protótipo: Documentos (explorador dos volumes), Processos (dossiês) e Busca nas folhas (texto do OCR). --}}
<nav class="abas-acervo" aria-label="O que ver no acervo">
    <a href="{{ route('inicio') }}" @if ($aba === 'documentos') aria-current="page"@endif>Documentos</a>
    <a href="{{ route('acervo.processos') }}" @if ($aba === 'processos') aria-current="page"@endif>Processos</a>
    <a href="{{ route('acervo.busca') }}" @if ($aba === 'busca') aria-current="page"@endif>Busca nas folhas</a>
</nav>
