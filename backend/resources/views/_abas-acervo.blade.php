{{-- Abas do Acervo, como no protótipo: Processos (dossiês, volumes e folhas) e Documentos (cadastro anterior). --}}
<nav class="abas-acervo" aria-label="Partes do acervo">
    <a href="{{ route('inicio') }}" @if ($aba === 'processos') aria-current="page"@endif>Processos</a>
    <a href="{{ route('acervo.documentos') }}" @if ($aba === 'documentos') aria-current="page"@endif>Documentos</a>
</nav>
