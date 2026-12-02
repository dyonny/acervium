/* Acervium · aviso de cookies das páginas públicas. Arquivo próprio, sem script inline (CSP).
   Guarda a escolha no cookie acervium_estatisticas ("sim" ou "nao", 1 ano). O servidor lê esse cookie e só libera
   as estatísticas da Cloudflare para quem aceitou; por isso a escolha vale a partir da próxima página. */
(function () {
  var NOME = 'acervium_estatisticas';
  var aviso = document.getElementById('aviso-cookies');

  function escolha() {
    var m = document.cookie.match(new RegExp('(?:^|; )' + NOME + '=(sim|nao)(?:;|$)'));
    return m ? m[1] : null;
  }
  function gravar(valor) {
    var seguro = location.protocol === 'https:' ? '; Secure' : '';
    document.cookie = NOME + '=' + valor + '; Max-Age=31536000; Path=/; SameSite=Lax' + seguro;
  }
  function fechar() {
    if (aviso) aviso.hidden = true;
  }
  function abrir() {
    if (!aviso) return;
    var marcado = document.getElementById('cookies-estatisticas');
    if (marcado) marcado.checked = escolha() === 'sim';
    aviso.hidden = false;
    var primeiro = aviso.querySelector('button:not([hidden])');
    if (primeiro) primeiro.focus();
  }

  if (aviso) {
    var painel = document.getElementById('cookies-gerenciar');
    var gerenciar = aviso.querySelector('[data-cookies="gerenciar"]');
    var salvar = aviso.querySelector('[data-cookies="salvar"]');
    aviso.querySelector('[data-cookies="aceitar"]').addEventListener('click', function () { gravar('sim'); fechar(); });
    aviso.querySelector('[data-cookies="rejeitar"]').addEventListener('click', function () { gravar('nao'); fechar(); });
    gerenciar.addEventListener('click', function () {
      var aberto = painel.hidden;
      painel.hidden = !aberto;
      salvar.hidden = !aberto;
      gerenciar.setAttribute('aria-expanded', aberto ? 'true' : 'false');
      if (aberto) document.getElementById('cookies-estatisticas').checked = escolha() === 'sim';
    });
    salvar.addEventListener('click', function () {
      gravar(document.getElementById('cookies-estatisticas').checked ? 'sim' : 'nao');
      fechar();
    });
    if (escolha() === null) aviso.hidden = false;
  }

  // "Gerenciar cookies" da Declaração de Cookies (/privacidade): reabre o aviso para mudar a escolha.
  document.querySelectorAll('[data-cookies="abrir"]').forEach(function (botao) {
    botao.addEventListener('click', abrir);
  });
})();
