{{-- Topo do site: marca, seções da página, Entrar e Pedir proposta. --}}
<header class="top escuro">
  <div class="wrap">
    <a class="brand" href="#inicio" aria-label="Acervium, início"><img src="{{ asset('img/acervium-simbolo.png') }}" alt="" width="34" height="34"><span>Acervium</span></a>
    <nav aria-label="Seções">
      <a href="#como-funciona">Como funciona</a>
      <a href="#organizacao">Organização</a>
      <a href="#seguranca-juridica">Segurança jurídica</a>
      <a href="#contratacao">Contratação</a>
      <a href="#perguntas">Perguntas</a>
    </nav>
    <div class="acoes">
      <a class="btn btn-ghost" href="{{ route('entrar') }}">Entrar</a>
      <a class="btn btn-main" href="#contato">Pedir proposta</a>
    </div>
  </div>
</header>
