{{-- Aviso de cookies (páginas públicas, só para visitantes). Fica escondido até o cookies.js ver que a pessoa ainda
     não escolheu. A escolha vai no cookie acervium_estatisticas (sim/nao); o servidor só libera as estatísticas
     da Cloudflare para quem aceitou (CabecalhosSeguranca). Sem JS, nada aparece e as estatísticas ficam desligadas. --}}
@if (auth()->guest() && in_array(request()->route()?->getName(), \App\Http\Middleware\CabecalhosSeguranca::ROTAS_COM_ESTATISTICAS, true))
<section class="cookies" id="aviso-cookies" aria-labelledby="cookies-titulo" hidden>
  <h2 class="cookies-titulo" id="cookies-titulo">Cookies e estatísticas</h2>
  <p class="cookies-texto">Usamos cookies só para o site funcionar: manter a sua sessão e proteger o formulário. As estatísticas de
    visitas, da Cloudflare, não usam cookies e só são ativadas se você aceitar. Saiba mais em nossa
    <a href="{{ route('privacidade') }}#cookies">Declaração de Cookies</a>.</p>
  <div class="cookies-gerenciar" id="cookies-gerenciar" hidden>
    <label class="cookies-opcao"><input type="checkbox" checked disabled> <span><strong>Necessários</strong> (sempre ativos): sessão e proteção do formulário.</span></label>
    <label class="cookies-opcao"><input type="checkbox" id="cookies-estatisticas"> <span><strong>Estatísticas de visitas</strong>: contagem de visitas e velocidade das páginas, sem cookies (Cloudflare).</span></label>
  </div>
  <div class="cookies-acoes">
    <button type="button" class="cookies-btn cookies-btn-texto" data-cookies="gerenciar" aria-expanded="false" aria-controls="cookies-gerenciar">Gerenciar cookies</button>
    <button type="button" class="cookies-btn cookies-btn-contorno" data-cookies="rejeitar">Rejeitar cookies</button>
    <button type="button" class="cookies-btn cookies-btn-principal" data-cookies="aceitar">Aceitar cookies</button>
    <button type="button" class="cookies-btn cookies-btn-principal" data-cookies="salvar" hidden>Salvar escolha</button>
  </div>
</section>
@endif
