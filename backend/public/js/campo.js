// Leitura do QR da caixa pelo celular (especificação, seção 13, item 13).
// Usa a câmera quando o navegador tem BarcodeDetector; senão, o operador digita o código.
// O servidor confere a assinatura do QR (acv1.…) antes de mostrar qualquer dado da caixa.
(function () {
  'use strict';
  const $ = (s) => document.querySelector(s);
  const csrf = () => (document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/) || [])[1];
  const SITUACAO = { no_arquivo: 'No arquivo', em_digitalizacao: 'Em digitalização', em_avaliacao: 'Em avaliação', emprestada: 'Emprestada' };
  const MOV = { saida_para_digitalizacao: 'Saída para digitalização', retorno_ao_arquivo: 'Retorno ao arquivo', envio_para_avaliacao: 'Envio para avaliação', emprestimo: 'Empréstimo', devolucao: 'Devolução' };
  let codigoAtual = null;
  let fluxo = null;

  function avisar(texto) { $('#mensagem').textContent = texto; }

  async function chamar(url, opcoes) {
    const cab = { Accept: 'application/json' };
    if (opcoes && opcoes.body) { cab['Content-Type'] = 'application/json'; const t = csrf(); if (t) cab['X-XSRF-TOKEN'] = decodeURIComponent(t); }
    const r = await fetch(url, Object.assign({ credentials: 'same-origin', headers: cab }, opcoes || {}));
    const dados = await r.json().catch(() => ({}));
    if (!r.ok) throw new Error(dados.message || 'Não foi possível consultar a caixa.');
    return dados;
  }

  function mostrar(caixa) {
    codigoAtual = caixa.codigo;
    $('#caixa-codigo').textContent = caixa.codigo;
    $('#caixa-endereco').textContent = caixa.endereco || 'Sem endereço cadastrado';
    $('#caixa-secretaria').textContent = caixa.secretaria || '—';
    $('#caixa-situacao').textContent = SITUACAO[caixa.situacao] || caixa.situacao;
    const lista = $('#caixa-movimentos');
    lista.textContent = '';
    (caixa.movimentacoes || []).forEach((m) => {
      const li = document.createElement('li');
      li.textContent = (MOV[m.tipo] || m.tipo) + ' — ' + (m.quando || '') + (m.por ? ', por ' + m.por : '');
      lista.appendChild(li);
    });
    if (!lista.children.length) { const li = document.createElement('li'); li.textContent = 'Nenhuma movimentação registrada.'; lista.appendChild(li); }
    $('#caixa').hidden = false;
    $('#titulo-caixa').focus();
  }

  async function consultar(token) {
    avisar('Conferindo o QR…');
    try {
      const caixa = await chamar('/api/caixas/qr?token=' + encodeURIComponent(token.trim()));
      mostrar(caixa);
      avisar('Caixa ' + caixa.codigo + ': ' + (SITUACAO[caixa.situacao] || caixa.situacao) + '.');
    } catch (e) {
      $('#caixa').hidden = true;
      avisar(e.message);
    }
  }

  $('#form-qr').addEventListener('submit', (e) => { e.preventDefault(); consultar($('#token').value); });

  document.querySelectorAll('[data-mov]').forEach((b) => b.addEventListener('click', async () => {
    if (!codigoAtual) return;
    try {
      const caixa = await chamar('/api/caixas/' + encodeURIComponent(codigoAtual) + '/movimentacoes', { method: 'POST', body: JSON.stringify({ tipo: b.dataset.mov }) });
      mostrar(caixa);
      avisar('Movimentação registrada: ' + (MOV[b.dataset.mov] || b.dataset.mov) + '.');
    } catch (e) { avisar(e.message); }
  }));

  const botaoCamera = $('#abrir-camera');
  if (!('BarcodeDetector' in window) || !navigator.mediaDevices) {
    botaoCamera.hidden = true;
    $('#sem-camera').hidden = false;
    return;
  }
  botaoCamera.addEventListener('click', async () => {
    try {
      const detector = new window.BarcodeDetector({ formats: ['qr_code'] });
      fluxo = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
      const video = $('#camera');
      video.srcObject = fluxo;
      video.hidden = false;
      await video.play();
      avisar('Câmera aberta. Aponte para o QR.');
      const ler = async () => {
        if (!fluxo) return;
        const codigos = await detector.detect(video).catch(() => []);
        if (codigos.length) {
          fluxo.getTracks().forEach((t) => t.stop());
          fluxo = null;
          video.hidden = true;
          $('#token').value = codigos[0].rawValue;
          consultar(codigos[0].rawValue);
          return;
        }
        requestAnimationFrame(ler);
      };
      ler();
    } catch (e) {
      avisar('Não foi possível abrir a câmera. Digite o código.');
    }
  });
})();
