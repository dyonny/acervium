/* Acervium: pedidos LAI (seção 13, item 10). Texto da API entra só por textContent. */
(function () {
  'use strict';
  const $ = (s) => document.querySelector(s);
  const aviso = $('#aviso');
  const SITUACAO = { aberto: 'Aberto', respondido: 'Respondido', negado: 'Negado', parcial: 'Acesso parcial' };
  const data = new Intl.DateTimeFormat('pt-BR');
  let atual = null;
  let voltarPara = null;

  function avisar(t) { aviso.textContent = t; }
  function xsrf() { const m = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/); return m ? decodeURIComponent(m[1]) : ''; }
  function dataBr(iso) { return iso ? data.format(new Date(iso.slice(0, 10) + 'T12:00:00')) : '—'; }

  async function api(url, metodo, corpo) {
    const cab = { Accept: 'application/json' };
    if (metodo) { cab['Content-Type'] = 'application/json'; cab['X-XSRF-TOKEN'] = xsrf(); }
    const r = await fetch(url, { method: metodo || 'GET', credentials: 'same-origin', headers: cab, body: corpo ? JSON.stringify(corpo) : undefined });
    const dados = await r.json().catch(() => ({}));
    if (!r.ok) {
      const erros = dados.errors ? Object.values(dados.errors).flat().join(' ') : '';
      throw new Error(dados.message && !erros ? dados.message : (erros || 'Não foi possível concluir (erro ' + r.status + ').'));
    }
    return dados;
  }

  function botao(rotulo, nomeAcessivel, acao) {
    const b = document.createElement('button');
    b.type = 'button';
    b.className = 'botao secundario';
    b.textContent = rotulo;
    b.setAttribute('aria-label', nomeAcessivel);
    b.addEventListener('click', () => { voltarPara = b; acao(); });
    return b;
  }

  function prazo(p) {
    if (p.situacao !== 'aberto') return dataBr(p.prazo_em);
    const d = p.dias_restantes;
    const resto = d < 0 ? 'vencido há ' + Math.abs(d) + ' dia(s)' : d === 0 ? 'vence hoje' : 'faltam ' + d + ' dia(s)';
    return dataBr(p.prazo_em) + ' (' + resto + (p.prorrogado ? ', prorrogado' : '') + ')';
  }

  async function carregar() {
    const { pedidos } = await api('/api/lai/pedidos');
    const corpo = $('#corpo-pedidos');
    corpo.textContent = '';
    if (!pedidos.length) {
      const tr = document.createElement('tr'); const td = document.createElement('td');
      td.colSpan = 6; td.textContent = 'Nenhum pedido registrado.'; tr.appendChild(td); corpo.appendChild(tr);
      return;
    }
    pedidos.forEach((p) => {
      const tr = document.createElement('tr');
      [p.protocolo, p.solicitante, dataBr(p.recebido_em), prazo(p), SITUACAO[p.situacao] || p.situacao].forEach((v) => {
        const td = document.createElement('td'); td.textContent = v; tr.appendChild(td);
      });
      const acoes = document.createElement('td');
      if (p.situacao === 'aberto') {
        if (!p.prorrogado) acoes.appendChild(botao('Prorrogar', 'Prorrogar o pedido ' + p.protocolo, () => abrir(p, 'prorrogar')));
        acoes.appendChild(botao('Responder', 'Responder o pedido ' + p.protocolo, () => abrir(p, 'responder')));
      } else {
        acoes.textContent = '—';
      }
      tr.appendChild(acoes);
      corpo.appendChild(tr);
    });
  }

  function abrir(p, tipo) {
    atual = p;
    $('#painel-acao').hidden = false;
    $('#form-prorrogar').hidden = tipo !== 'prorrogar';
    $('#form-responder').hidden = tipo !== 'responder';
    $('#t-acao').textContent = (tipo === 'prorrogar' ? 'Prorrogar ' : 'Responder ') + p.protocolo;
    $('#t-acao').focus();
  }

  function fechar() {
    $('#painel-acao').hidden = true;
    atual = null;
    if (voltarPara && document.body.contains(voltarPara)) voltarPara.focus(); else $('#titulo-lai').focus();
  }
  document.querySelectorAll('[data-fechar]').forEach((b) => b.addEventListener('click', fechar));

  $('#form-prorrogar').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    try {
      const p = await api('/api/lai/pedidos/' + encodeURIComponent(atual.protocolo) + '/prorrogacao', 'POST', { motivo: $('#motivo').value });
      $('#motivo').value = '';
      voltarPara = null;
      await carregar(); fechar();
      avisar('Pedido ' + p.protocolo + ' prorrogado. Novo prazo: ' + dataBr(p.prazo_em) + '.');
    } catch (e) { avisar(e.message); $('#motivo').focus(); }
  });

  $('#form-responder').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const corpo = { situacao: $('#situacao').value, resposta: $('#resposta').value };
    if ($('#dossie').value.trim()) corpo.dossie = $('#dossie').value.trim();
    try {
      const p = await api('/api/lai/pedidos/' + encodeURIComponent(atual.protocolo) + '/resposta', 'POST', corpo);
      $('#resposta').value = ''; $('#dossie').value = '';
      voltarPara = null;
      await carregar(); fechar();
      avisar('Pedido ' + p.protocolo + ': ' + (SITUACAO[p.situacao] || p.situacao) + '.');
    } catch (e) { avisar(e.message); $('#resposta').focus(); }
  });

  $('#form-novo').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const corpo = { solicitante: $('#solicitante').value, descricao: $('#descricao').value, recebido_em: $('#recebido').value };
    if ($('#protocolo').value.trim()) corpo.protocolo = $('#protocolo').value.trim();
    try {
      const p = await api('/api/lai/pedidos', 'POST', corpo);
      ['#solicitante', '#descricao', '#protocolo'].forEach((s) => { $(s).value = ''; });
      await carregar();
      avisar('Pedido ' + p.protocolo + ' registrado. Prazo: ' + dataBr(p.prazo_em) + '.');
    } catch (e) { avisar(e.message); }
  });

  carregar().catch((e) => avisar('Não foi possível carregar os pedidos: ' + e.message));
})();
