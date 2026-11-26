/* Acervium: tela de gestão do contrato (seções 12 e 13). Texto da API entra só por textContent. */
(function () {
  'use strict';
  const $ = (s) => document.querySelector(s);
  const aviso = $('#aviso');
  const FINALIDADE = { exportacao: 'Exportação completa', devolucao: 'Devolução do acervo' };
  const data = new Intl.DateTimeFormat('pt-BR');

  function avisar(texto) { aviso.textContent = texto; }
  function xsrf() { const m = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/); return m ? decodeURIComponent(m[1]) : ''; }

  async function api(url, metodo, corpo) {
    const cab = { Accept: 'application/json' };
    if (metodo && metodo !== 'GET') { cab['Content-Type'] = 'application/json'; cab['X-XSRF-TOKEN'] = xsrf(); }
    const r = await fetch(url, { method: metodo || 'GET', credentials: 'same-origin', headers: cab, body: corpo ? JSON.stringify(corpo) : undefined });
    const dados = await r.json().catch(() => ({}));
    if (!r.ok) throw new Error(dados.message || 'Não foi possível concluir (erro ' + r.status + ').');
    return dados;
  }

  function linhas(corpo, itens, colunas, vazio) {
    corpo.textContent = '';
    if (!itens.length) {
      const tr = document.createElement('tr');
      const td = document.createElement('td');
      td.colSpan = colunas;
      td.textContent = vazio;
      tr.appendChild(td);
      corpo.appendChild(tr);
      return;
    }
    itens.forEach((celulas) => {
      const tr = document.createElement('tr');
      celulas.forEach((c) => {
        const td = document.createElement('td');
        if (c instanceof Node) td.appendChild(c); else td.textContent = c === null || c === undefined ? '—' : String(c);
        tr.appendChild(td);
      });
      corpo.appendChild(tr);
    });
  }

  function dataBr(iso) { return iso ? data.format(new Date(iso.length === 10 ? iso + 'T12:00:00' : iso.replace(' ', 'T'))) : '—'; }

  async function carregarAlertas() {
    const { alertas } = await api('/api/gestao/alertas');
    linhas($('#corpo-alertas'), alertas.map((a) => [a.rotulo, a.mensagem, dataBr(a.vence_em)]), 3, 'Nenhum alerta aberto.');
  }

  async function carregarMedicao() {
    const competencia = $('#competencia').value;
    $('#csv-medicao').href = '/api/gestao/medicao?formato=csv&competencia=' + encodeURIComponent(competencia);
    const b = await api('/api/gestao/medicao?competencia=' + encodeURIComponent(competencia));
    $('#total-medicao').textContent = 'Competência ' + b.competencia + ': ' + b.total.paginas.toLocaleString('pt-BR') + ' páginas certificadas em ' + b.total.volumes + ' volume(s).';
    linhas($('#corpo-medicao'), b.por_secretaria.map((s) => [s.chave, s.volumes, s.paginas.toLocaleString('pt-BR')]), 3, 'Nenhuma página certificada nesta competência.');
    return b;
  }

  async function carregarProdutividade() {
    const p = await api('/api/gestao/produtividade?de=' + encodeURIComponent($('#de').value) + '&ate=' + encodeURIComponent($('#ate').value));
    const conv = (l) => [l.rotulo, l.lotes, l.paginas.toLocaleString('pt-BR'), l.horas.toLocaleString('pt-BR'), l.paginas_por_hora === null ? '—' : l.paginas_por_hora.toLocaleString('pt-BR'), l.volumes_certificados];
    linhas($('#corpo-operador'), p.por_operador.map(conv), 6, 'Nenhum lote no período.');
    linhas($('#corpo-estacao'), p.por_estacao.map(conv), 6, 'Nenhum lote no período.');
    return p;
  }

  async function carregarPacotes() {
    const { pacotes } = await api('/api/gestao/exportacoes');
    linhas($('#corpo-pacotes'), pacotes.map((p) => {
      let acao = '—';
      if (p.finalidade === 'devolucao') {
        acao = document.createElement('button');
        acao.type = 'button';
        acao.className = 'botao secundario';
        acao.textContent = 'Relatório de devolução';
        acao.setAttribute('aria-label', 'Relatório de devolução do pacote gerado em ' + dataBr(p.gerado_em));
        acao.addEventListener('click', async () => {
          try {
            const r = await api('/api/gestao/exportacoes/' + p.id + '/relatorio-devolucao', 'POST');
            avisar('Relatório de devolução assinado: ' + r.volumes.length + ' volume(s). Hash do relatório: ' + r.hash_relatorio_sha256 + '.');
          } catch (e) { avisar(e.message); }
        });
      }
      return [dataBr(p.gerado_em), FINALIDADE[p.finalidade] || p.finalidade, p.dossies, p.volumes, p.hash_manifesto.slice(0, 16) + '…', acao];
    }), 6, 'Nenhum pacote gerado ainda.');
  }

  async function carregarEstacoes() {
    const { recebimentos } = await api('/api/estacao/recebimentos');
    linhas($('#corpo-estacoes'), recebimentos.map((r) => {
      const form = document.createElement('form');
      form.className = 'em-linha';
      form.setAttribute('aria-label', 'Ligar ' + r.arquivo + ' a um volume');
      const campo = (rotulo, tipo, tamanho) => {
        const id = 'r' + r.id + '-' + rotulo.toLowerCase();
        const label = document.createElement('label'); label.htmlFor = id; label.textContent = rotulo;
        const input = document.createElement('input'); input.id = id; input.type = tipo; input.required = true; input.size = tamanho;
        form.append(label, input);
        return input;
      };
      const dossie = campo('Processo', 'text', 14);
      dossie.placeholder = 'PA-0000-0000';
      const volume = campo('Volume', 'number', 4);
      volume.min = '1';
      const enviar = document.createElement('button'); enviar.type = 'submit'; enviar.className = 'botao'; enviar.textContent = 'Ligar e pedir OCR';
      form.append(enviar);
      form.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        try {
          const res = await api('/api/estacao/recebimentos/' + r.id + '/vinculo', 'POST', { dossie: dossie.value.trim(), volume: Number(volume.value) });
          await carregarEstacoes();
          $('#t-estacoes').focus();
          avisar(r.arquivo + ' ligado ao processo ' + res.dossie + ', volume ' + res.volume + '. ' + (res.ocr_pedido ? 'OCR pedido.' : res.aviso));
        } catch (e) { avisar(e.message); dossie.focus(); }
      });
      return [r.estacao, r.lote, r.arquivo, r.paginas, dataBr(r.capturado_em), form];
    }), 6, 'Nenhum arquivo aguardando.');
  }

  $('#gerar-alertas').addEventListener('click', async () => {
    try {
      const { por_tipo: t } = await api('/api/gestao/alertas/gerar', 'POST');
      await carregarAlertas();
      avisar('Alertas atualizados: ' + Object.values(t).reduce((a, b) => a + b, 0) + ' aberto(s).');
    } catch (e) { avisar(e.message); }
  });

  $('#form-medicao').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    try { const b = await carregarMedicao(); avisar('Boletim de ' + b.competencia + ' gerado.'); } catch (e) { avisar(e.message); }
  });

  $('#form-produtividade').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    try { const p = await carregarProdutividade(); avisar('Produtividade de ' + dataBr(p.periodo.de) + ' a ' + dataBr(p.periodo.ate) + ': ' + p.total.paginas.toLocaleString('pt-BR') + ' páginas.'); } catch (e) { avisar(e.message); }
  });

  $('#procurar-duplicatas').addEventListener('click', async () => {
    try {
      const { pares } = await api('/api/gestao/duplicatas');
      linhas($('#corpo-duplicatas'), pares.map((p) => [p.rotulo_a, p.rotulo_b, p.criterios.join(' e ')]), 3, 'Nenhuma duplicata encontrada.');
      avisar(pares.length + ' par(es) de páginas possivelmente duplicadas.');
    } catch (e) { avisar(e.message); }
  });

  document.querySelectorAll('[data-exportar]').forEach((b) => b.addEventListener('click', async () => {
    b.disabled = true;
    avisar('Gerando o pacote… pode levar alguns minutos.');
    try {
      const p = await api('/api/gestao/exportacoes', 'POST', { finalidade: b.dataset.exportar });
      await carregarPacotes();
      avisar((FINALIDADE[p.finalidade] || 'Pacote') + ' gerado: ' + p.dossies + ' dossiês, ' + p.volumes + ' volumes.');
    } catch (e) { avisar(e.message); } finally { b.disabled = false; b.focus(); }
  }));

  Promise.all([carregarAlertas(), carregarMedicao(), carregarProdutividade(), carregarPacotes(), carregarEstacoes()])
    .catch((e) => avisar('Parte da tela não carregou: ' + e.message));
})();
