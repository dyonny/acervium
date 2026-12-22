/*
 * Acervo › Documentos (como a tela "acervo" do protótipo): pastas Secretaria › Série › Ano, filtros com contagem,
 * visões salvas, gráfico por ano, lista com rolagem leve, prévia do volume, teclado e Tela cheia.
 * Os volumes chegam na própria página (só os que o perfil pode abrir); aqui só se filtra e se mostra.
 */
(function () {
    'use strict';
    var raiz = document.getElementById('acervo');
    var fonte = document.getElementById('acervo-dados');
    if (!raiz || !fonte) { return; }
    var dados;
    try { dados = JSON.parse(fonte.textContent); } catch (e) { return; }
    var TODOS = dados.itens || [];
    var NOME_SEC = {};
    (dados.fundos || []).forEach(function (f) { NOME_SEC[f.sigla] = f.nome_curto; });

    var STS = [['certificado', 'Certificado', 'ok'], ['sem_certificacao', 'Sem certificação', 'marca'], ['em_conferencia', 'Aguardando certificação', 'atencao'], ['capturado', 'Aguardando OCR', 'atencao'], ['bloqueado', 'Bloqueado', 'critico']];
    var SIGS = [['publico', 'Público', 'ok'], ['restrito', 'Restrito', 'atencao'], ['sigiloso', 'Sigiloso', 'critico']];
    var rotulo = function (lista, k) { for (var i = 0; i < lista.length; i++) { if (lista[i][0] === k) { return lista[i]; } } return [k, k, '']; };
    var DEST = { eliminacao: 'eliminação', guarda_permanente: 'guarda permanente' };
    var ano0 = (dados.anoAtual || new Date().getFullYear()) - 4;
    var VISOES = [
        ['todos', 'Todo o acervo', {}],
        ['recentes', 'Últimos 5 anos', { y0: ano0 }],
        ['cert', 'Certificados', { sts: ['certificado'] }],
        ['semcert', 'Sem certificação', { sts: ['sem_certificacao'] }],
        ['pend', 'Aguardando certificação', { sts: ['capturado', 'em_conferencia'] }],
        ['sig', 'Sigilosos', { sigs: ['sigiloso'] }]
    ].filter(function (v) { return !v[2].sigs || TODOS.some(function (d) { return d.sig === 'sigiloso'; }); });

    var EX = { q: '', sec: null, cls: null, ano: null, y0: null, tipos: {}, sts: {}, sigs: {}, visao: 'todos', ordem: 'ano-desc', act: 0 };
    var F = [];
    var ALT = 52;

    var $ = function (id) { return document.getElementById(id); };
    var esc = function (s) { return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
    var fmt = function (n) { return Number(n || 0).toLocaleString('pt-BR'); };
    var vazio = function (o) { for (var k in o) { if (o[k]) { return false; } } return true; };
    var selo = function (lista, k) { var r = rotulo(lista, k); return '<span class="selo ' + r[2] + '">' + esc(r[1]) + '</span>'; };
    var nomeSec = function (s) { return NOME_SEC[s] || s; };

    /* Filtro; "pular" ignora um critério para contar as opções dele sem que ele mesmo as esconda. */
    var passa = function (d, pular) {
        var q = EX.q.trim().toLowerCase();
        if (q && (d.t + ' ' + d.c + ' ' + (d.num || '') + ' ' + (d.int || '') + ' ' + (d.cx || '')).toLowerCase().indexOf(q) < 0) { return false; }
        if (pular !== 'sec' && pular !== 'arvore' && EX.sec && d.sec !== EX.sec) { return false; }
        if (pular !== 'cls' && pular !== 'arvore' && EX.cls !== null && d.ci !== EX.cls) { return false; }
        if (pular !== 'ano' && pular !== 'arvore' && EX.ano && d.ano !== EX.ano) { return false; }
        if (EX.y0 && d.ano < EX.y0) { return false; }
        if (pular !== 'tipo' && !vazio(EX.tipos) && !EX.tipos[d.tp]) { return false; }
        if (pular !== 'st' && !vazio(EX.sts) && !EX.sts[d.st]) { return false; }
        if (pular !== 'sig' && !vazio(EX.sigs) && !EX.sigs[d.sig]) { return false; }
        return true;
    };
    var contar = function (pular, chave) {
        var m = {};
        TODOS.forEach(function (d) { if (passa(d, pular)) { var k = chave(d); m[k] = (m[k] || 0) + 1; } });
        return m;
    };

    var calcular = function () {
        F = TODOS.filter(function (d) { return passa(d); });
        var p = EX.ordem.split('-'), k = p[0], m = p[1] === 'asc' ? 1 : -1;
        F.sort(function (a, b) {
            if (k === 'titulo') { return a.t.localeCompare(b.t, 'pt-BR') * m; }
            if (k === 'tipo') { return a.tp.localeCompare(b.tp, 'pt-BR') * m; }
            if (k === 'pg') { return (a.pg - b.pg) * m; }
            return ((a.ano - b.ano) || a.c.localeCompare(b.c) || (a.v - b.v)) * m;
        });
        if (EX.act >= F.length) { EX.act = 0; }
    };

    /* Pastas: Secretaria › Série (classe) › Ano, cada nível aberto pelo de cima. */
    var arvore = function () {
        var porSec = {}, html = '<h2 class="ex-h" id="h-pastas">Pastas</h2><ul class="ex-arvore" aria-labelledby="h-pastas">';
        TODOS.forEach(function (d) { if (passa(d, 'arvore')) { porSec[d.sec] = (porSec[d.sec] || 0) + 1; } });
        var secs = Object.keys(porSec).sort(function (a, b) { return nomeSec(a).localeCompare(nomeSec(b), 'pt-BR'); });
        if (!secs.length) { return html + '<li class="ajuda">Nada com esses filtros.</li></ul>'; }
        secs.forEach(function (s) {
            var aberto = EX.sec === s;
            html += '<li><button type="button" data-sec="' + esc(s) + '" aria-expanded="' + aberto + '"' + (aberto && EX.cls === null ? ' aria-current="true"' : '') + '><span>' + esc(nomeSec(s)) + '</span><span class="c">' + fmt(porSec[s]) + '</span></button>';
            if (aberto) {
                var porCls = {}, nomes = {};
                TODOS.forEach(function (d) { if (d.sec === s && passa(d, 'arvore')) { porCls[d.ci] = (porCls[d.ci] || 0) + 1; nomes[d.ci] = d.cl; } });
                html += '<ul>';
                Object.keys(porCls).sort(function (a, b) { return nomes[a].localeCompare(nomes[b], 'pt-BR'); }).forEach(function (ci) {
                    var abertoC = EX.cls === Number(ci);
                    html += '<li><button type="button" data-cls="' + esc(ci) + '" aria-expanded="' + abertoC + '"' + (abertoC && !EX.ano ? ' aria-current="true"' : '') + '><span>' + esc(nomes[ci] || 'Sem classe') + '</span><span class="c">' + fmt(porCls[ci]) + '</span></button>';
                    if (abertoC) {
                        var porAno = {};
                        TODOS.forEach(function (d) { if (d.sec === s && d.ci === Number(ci) && passa(d, 'arvore')) { porAno[d.ano] = (porAno[d.ano] || 0) + 1; } });
                        html += '<ul>' + Object.keys(porAno).sort().reverse().map(function (a) {
                            return '<li><button type="button" data-ano-arvore="' + a + '"' + (EX.ano === Number(a) ? ' aria-current="true"' : '') + '><span>' + a + '</span><span class="c">' + fmt(porAno[a]) + '</span></button></li>';
                        }).join('') + '</ul>';
                    }
                    html += '</li>';
                });
                html += '</ul>';
            }
            html += '</li>';
        });
        return html + '</ul>';
    };

    var grupo = function (id, titulo, opcoes, marcados, dataAttr) {
        if (!opcoes.length) { return ''; }
        return '<h2 class="ex-h" id="' + id + '">' + titulo + '</h2><div role="group" aria-labelledby="' + id + '">' + opcoes.map(function (o) {
            return '<label class="ex-fc"><input type="checkbox" ' + dataAttr + '="' + esc(o[0]) + '"' + (marcados[o[0]] ? ' checked' : '') + '><span>' + esc(o[1]) + '</span><span class="c">' + fmt(o[2]) + '</span></label>';
        }).join('') + '</div>';
    };

    var lado = function () {
        var cT = contar('tipo', function (d) { return d.tp; });
        var cS = contar('st', function (d) { return d.st; });
        var cG = contar('sig', function (d) { return d.sig; });
        var tipos = {};
        TODOS.forEach(function (d) { tipos[d.tp] = 1; });
        Object.keys(EX.tipos).forEach(function (t) { tipos[t] = 1; });
        var presentesS = {}, presentesG = {};
        TODOS.forEach(function (d) { presentesS[d.st] = 1; presentesG[d.sig] = 1; });
        return arvore()
            + grupo('h-tipo', 'Tipo documental', Object.keys(tipos).sort(function (a, b) { return a.localeCompare(b, 'pt-BR'); }).map(function (t) { return [t, t, cT[t] || 0]; }), EX.tipos, 'data-tipo')
            + grupo('h-st', 'Situação', STS.filter(function (s) { return presentesS[s[0]]; }).map(function (s) { return [s[0], s[1], cS[s[0]] || 0]; }), EX.sts, 'data-st')
            + grupo('h-sig', 'Acesso', SIGS.filter(function (s) { return presentesG[s[0]]; }).map(function (s) { return [s[0], s[1], cG[s[0]] || 0]; }), EX.sigs, 'data-sig');
    };

    var historico = function () {
        if (!TODOS.length) { return ''; }
        var c = contar('ano', function (d) { return d.ano; });
        var anos = TODOS.map(function (d) { return d.ano; });
        var fim = Math.max.apply(null, anos), ini = Math.max(Math.min.apply(null, anos), fim - 39);
        var mx = 1, ys = [];
        for (var y = ini; y <= fim; y++) { ys.push(y); mx = Math.max(mx, c[y] || 0); }
        return '<div class="ex-hist-cab"><b>Volumes por ano</b><span class="ajuda">' + (EX.ano ? 'Mostrando só ' + EX.ano + '. ' : '') + 'Clique numa barra para filtrar o ano.</span>'
            + (EX.ano ? '<button type="button" class="btn btn-secundario btn-sm" data-ano="">Ver todos os anos</button>' : '') + '</div>'
            + '<div class="ex-barras" role="group" aria-label="Filtrar por ano">' + ys.map(function (y) {
                var n = c[y] || 0;
                return '<button type="button" class="ex-barra-ano' + (EX.ano && EX.ano !== y ? ' apagada' : '') + '" data-ano="' + y + '" aria-pressed="' + (EX.ano === y) + '" aria-label="' + y + ': ' + fmt(n) + ' volumes" title="' + y + ': ' + fmt(n) + '"><i data-alt="' + Math.round(n / mx * 100) + '"></i></button>';
            }).join('') + '</div><div class="ex-anos" aria-hidden="true">' + ys.map(function (y) { return '<span>' + (y === ini || y === fim || y % 5 === 0 ? y : '') + '</span>'; }).join('') + '</div>';
    };

    var migalhas = function () {
        var p = [];
        if (EX.sec) { p.push(['sec', nomeSec(EX.sec)]); }
        if (EX.cls !== null) { var d = TODOS.filter(function (x) { return x.ci === EX.cls; })[0]; p.push(['cls', d ? d.cl : 'classe']); }
        if (EX.ano) { p.push(['ano', String(EX.ano)]); }
        if (EX.y0) { p.push(['y0', 'desde ' + EX.y0]); }
        Object.keys(EX.tipos).forEach(function (t) { if (EX.tipos[t]) { p.push(['tipo', t]); } });
        Object.keys(EX.sts).forEach(function (s) { if (EX.sts[s]) { p.push(['st', rotulo(STS, s)[1], s]); } });
        Object.keys(EX.sigs).forEach(function (s) { if (EX.sigs[s]) { p.push(['sig', rotulo(SIGS, s)[1], s]); } });
        if (EX.q.trim()) { p.push(['q', '"' + EX.q.trim() + '"']); }
        return '<span><b>' + fmt(F.length) + '</b> de ' + fmt(TODOS.length) + ' volumes</span>' + p.map(function (x) {
            return '<button type="button" data-tirar="' + x[0] + '" data-v="' + esc(x[2] || x[1]) + '" aria-label="Tirar o filtro ' + esc(x[1]) + '">' + esc(x[1]) + ' ✕</button>';
        }).join('') + (p.length ? '<button type="button" data-tirar="tudo">Limpar filtros</button>' : '');
    };

    var linha = function (d, i) {
        var sub = esc(d.c) + (d.nv > 1 ? ' · vol. ' + d.v : '') + ' · ' + esc(nomeSec(d.sec)) + (d.cx ? ' · caixa ' + esc(d.cx) : '');
        return '<div role="option" id="ex-op-' + i + '" aria-selected="' + (i === EX.act) + '" class="ex-linha' + (i === EX.act ? ' ativa' : '') + '" data-i="' + i + '">'
            + '<span class="ex-tipo" aria-hidden="true">' + esc((d.tp || '?').charAt(0)) + '</span>'
            + '<span class="ex-ti"><b>' + esc(d.t) + '</b><small>' + sub + '</small></span>'
            + '<span class="ex-corta">' + esc(d.tp) + '</span><span class="num">' + d.ano + '</span><span class="num">' + fmt(d.pg) + '</span>'
            + '<span>' + selo(STS, d.st) + '</span><span>' + selo(SIGS, d.sig) + '</span></div>';
    };

    var desenhar = function () {
        var lista = $('ex-lista'), altura = $('ex-altura'), linhas = $('ex-linhas');
        lista.setAttribute('aria-activedescendant', F.length ? 'ex-op-' + EX.act : '');
        lista.setAttribute('aria-label', 'Volumes do acervo (' + fmt(F.length) + ')');
        if (!F.length) {
            altura.style.height = 'auto';
            linhas.innerHTML = '<p class="ex-vazio">' + (TODOS.length
                ? 'Nenhum volume com esses filtros. Tire algum filtro ou <button type="button" class="btn btn-secundario btn-sm" data-tirar="tudo">limpe todos</button>.'
                : 'Nenhum volume liberado para o seu perfil ainda. O que for enviado pela Digitalização aparece aqui depois da conferência.') + '</p>';
            return;
        }
        var topo = lista.scrollTop, h = lista.clientHeight || 520;
        var a = Math.max(0, Math.floor(topo / ALT) - 10), b = Math.min(F.length, Math.ceil((topo + h) / ALT) + 10);
        altura.style.height = (F.length * ALT) + 'px';
        var html = '';
        for (var i = a; i < b; i++) { html += linha(F[i], i); }
        linhas.innerHTML = html;
        // A CSP do site bloqueia style="" no HTML; a posição de cada linha vai pelo CSSOM, que ela permite.
        Array.prototype.forEach.call(linhas.querySelectorAll('.ex-linha'), function (el) {
            el.style.top = (parseInt(el.getAttribute('data-i'), 10) * ALT) + 'px';
        });
    };

    var textoCache = {}, textoTimer = null;
    var previa = function () {
        var d = F[EX.act], el = $('ex-previa');
        if (!d) { el.innerHTML = '<p class="ex-vazio">Selecione um volume para ver a prévia.</p>'; return; }
        var guarda = [d.prazo, DEST[d.dest] || d.dest].filter(Boolean).join(' · ');
        el.innerHTML = '<div class="ex-folha" aria-hidden="true">' + (d.st === 'certificado' ? '<span class="ex-carimbo">CONFERE<br>ORIGINAL</span>' : '') + '<pre id="ex-trecho">…</pre></div>'
            + '<h2 class="ex-pv-titulo">' + esc(d.t) + '</h2><p class="ex-selos">' + selo(STS, d.st) + ' ' + selo(SIGS, d.sig) + '</p>'
            + '<dl class="meta-lista">'
            + '<dt>Identificador</dt><dd class="mono">' + esc(d.c) + (d.nv > 1 ? ' · volume ' + d.v + ' de ' + d.nv : '') + '</dd>'
            + (d.int ? '<dt>Interessado</dt><dd>' + esc(d.int) + '</dd>' : '')
            + '<dt>Tipo</dt><dd>' + esc(d.tp) + '</dd>'
            + '<dt>Classe</dt><dd>' + esc(d.cl || '—') + '</dd>'
            + '<dt>Secretaria</dt><dd>' + esc(nomeSec(d.sec)) + '</dd>'
            + '<dt>Ano</dt><dd>' + d.ano + '</dd>'
            + '<dt>Folhas</dt><dd>' + fmt(d.pg) + '</dd>'
            + '<dt>Original</dt><dd>' + (d.cx ? 'Caixa <span class="mono">' + esc(d.cx) + '</span>' + (d.dep ? ', ' + esc(d.dep) : '') : (d.st === 'sem_certificacao' ? 'Papel mantido como original' : 'Caixa não informada')) + '</dd>'
            + '<dt>Guarda</dt><dd>' + esc(guarda || '—') + '</dd>'
            + '</dl>'
            + (d.st === 'sem_certificacao' ? '<p class="ajuda">Sem certificação: esta cópia não substitui o papel.</p>' : '')
            + '<a class="btn btn-primario btn-sm" href="' + esc(d.u) + '">Abrir no leitor</a>';
        clearTimeout(textoTimer);
        var mostrar = function (t) { var p = $('ex-trecho'); if (p && F[EX.act] === d) { p.textContent = t ? t.slice(0, 600) : '(sem texto do OCR na primeira folha)'; } };
        if (textoCache[d.tx] !== undefined) { mostrar(textoCache[d.tx]); return; }
        textoTimer = setTimeout(function () {
            fetch(d.tx, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                .then(function (r) { return r.ok ? r.json() : { texto: '' }; })
                .then(function (j) { textoCache[d.tx] = j.texto || ''; mostrar(textoCache[d.tx]); })
                .catch(function () { mostrar(''); });
        }, 250);
    };

    var visoes = function () {
        $('ex-visoes').innerHTML = VISOES.map(function (v) {
            return '<button type="button" class="ex-chip" data-visao="' + v[0] + '" aria-pressed="' + (EX.visao === v[0]) + '">' + esc(v[1]) + '</button>';
        }).join('');
    };

    var atualizar = function (voltarAoTopo) {
        calcular();
        if (voltarAoTopo) { EX.act = 0; $('ex-lista').scrollTop = 0; }
        var foco = document.activeElement, idFoco = foco && foco.getAttribute && (foco.getAttribute('data-sec') || foco.getAttribute('data-cls') || foco.getAttribute('data-tipo') || foco.getAttribute('data-st') || foco.getAttribute('data-sig'));
        $('ex-lado').innerHTML = lado();
        $('ex-hist').innerHTML = historico();
        // Altura das barras do gráfico pelo CSSOM (a CSP bloqueia style="" no HTML).
        Array.prototype.forEach.call($('ex-hist').querySelectorAll('i[data-alt]'), function (el) {
            el.style.height = el.getAttribute('data-alt') + '%';
        });
        $('ex-migalhas').innerHTML = migalhas();
        visoes();
        desenhar();
        previa();
        if (idFoco) {
            var alvo = $('ex-lado').querySelector('[data-sec="' + idFoco + '"],[data-cls="' + idFoco + '"],[data-tipo="' + idFoco + '"],[data-st="' + idFoco + '"],[data-sig="' + idFoco + '"]');
            if (alvo) { alvo.focus(); }
        }
    };

    var ativar = function (i, rolar) {
        if (!F.length) { return; }
        EX.act = Math.max(0, Math.min(F.length - 1, i));
        if (rolar) {
            var lista = $('ex-lista'), y = EX.act * ALT;
            if (y < lista.scrollTop) { lista.scrollTop = y; } else if (y + ALT > lista.scrollTop + lista.clientHeight) { lista.scrollTop = y + ALT - lista.clientHeight; }
        }
        desenhar();
        previa();
    };
    var abrir = function (i) { if (F[i]) { window.location.href = F[i].u; } };
    var limpar = function () { EX.q = ''; EX.sec = null; EX.cls = null; EX.ano = null; EX.y0 = null; EX.tipos = {}; EX.sts = {}; EX.sigs = {}; $('ex-q').value = ''; };

    /* Eventos */
    $('ex-lado').addEventListener('click', function (e) {
        var b = e.target.closest('button');
        if (!b) { return; }
        EX.visao = null;
        if (b.hasAttribute('data-sec')) { var s = b.getAttribute('data-sec'); if (EX.sec === s && EX.cls === null) { EX.sec = null; } else { EX.sec = s; } EX.cls = null; EX.ano = null; }
        else if (b.hasAttribute('data-cls')) { var c = Number(b.getAttribute('data-cls')); if (EX.cls === c && !EX.ano) { EX.cls = null; } else { EX.cls = c; } EX.ano = null; }
        else if (b.hasAttribute('data-ano-arvore')) { var a = Number(b.getAttribute('data-ano-arvore')); EX.ano = EX.ano === a ? null : a; }
        atualizar(true);
    });
    $('ex-lado').addEventListener('change', function (e) {
        var i = e.target;
        var mapa = [['data-tipo', 'tipos'], ['data-st', 'sts'], ['data-sig', 'sigs']];
        mapa.forEach(function (m) { if (i.hasAttribute(m[0])) { var k = i.getAttribute(m[0]); if (i.checked) { EX[m[1]][k] = true; } else { delete EX[m[1]][k]; } } });
        EX.visao = null;
        atualizar(true);
    });
    $('ex-hist').addEventListener('click', function (e) {
        var b = e.target.closest('[data-ano]');
        if (!b) { return; }
        var a = b.getAttribute('data-ano');
        EX.ano = a === '' || EX.ano === Number(a) ? null : Number(a);
        EX.visao = null;
        atualizar(true);
    });
    $('ex-visoes').addEventListener('click', function (e) {
        var b = e.target.closest('[data-visao]');
        if (!b) { return; }
        var v = VISOES.filter(function (x) { return x[0] === b.getAttribute('data-visao'); })[0];
        limpar();
        EX.visao = v[0];
        EX.y0 = v[2].y0 || null;
        (v[2].sts || []).forEach(function (s) { EX.sts[s] = true; });
        (v[2].sigs || []).forEach(function (s) { EX.sigs[s] = true; });
        atualizar(true);
    });
    var tirar = function (e) {
        var b = e.target.closest('[data-tirar]');
        if (!b) { return; }
        var k = b.getAttribute('data-tirar'), v = b.getAttribute('data-v');
        if (k === 'tudo') { limpar(); EX.visao = 'todos'; }
        else if (k === 'sec') { EX.sec = null; EX.cls = null; EX.ano = null; }
        else if (k === 'cls') { EX.cls = null; EX.ano = null; }
        else if (k === 'ano') { EX.ano = null; }
        else if (k === 'y0') { EX.y0 = null; }
        else if (k === 'tipo') { delete EX.tipos[v]; }
        else if (k === 'st') { delete EX.sts[v]; }
        else if (k === 'sig') { delete EX.sigs[v]; }
        else if (k === 'q') { EX.q = ''; $('ex-q').value = ''; }
        if (k !== 'tudo') { EX.visao = null; }
        atualizar(true);
        var m = $('ex-migalhas').querySelector('button');
        if (m) { m.focus(); } else { $('ex-lista').focus(); }
    };
    $('ex-migalhas').addEventListener('click', tirar);
    $('ex-linhas').addEventListener('click', function (e) {
        tirar(e);
        var l = e.target.closest('[data-i]');
        if (l) { ativar(Number(l.getAttribute('data-i')), false); $('ex-lista').focus(); }
    });
    $('ex-linhas').addEventListener('dblclick', function (e) { var l = e.target.closest('[data-i]'); if (l) { abrir(Number(l.getAttribute('data-i'))); } });
    var tq;
    $('ex-q').addEventListener('input', function (e) { clearTimeout(tq); tq = setTimeout(function () { EX.q = e.target.value; EX.visao = null; atualizar(true); }, 180); });
    $('ex-ordem').addEventListener('change', function (e) { EX.ordem = e.target.value; atualizar(true); });
    var raf = 0;
    $('ex-lista').addEventListener('scroll', function () { cancelAnimationFrame(raf); raf = requestAnimationFrame(desenhar); });
    $('ex-lista').addEventListener('keydown', function (e) {
        if (!F.length) { return; }
        var passo = { ArrowDown: 1, ArrowUp: -1, PageDown: 8, PageUp: -8 }[e.key];
        if (passo) { e.preventDefault(); ativar(EX.act + passo, true); }
        else if (e.key === 'Home') { e.preventDefault(); ativar(0, true); }
        else if (e.key === 'End') { e.preventDefault(); ativar(F.length - 1, true); }
        else if (e.key === 'Enter') { e.preventDefault(); abrir(EX.act); }
    });
    $('ex-filtros').addEventListener('click', function () {
        var l = $('ex-lado'), aberto = !l.classList.contains('aberto');
        l.classList.toggle('aberto', aberto);
        this.setAttribute('aria-expanded', aberto ? 'true' : 'false');
    });

    /* Tela cheia: o explorador ocupa a tela, com pastas, lista e prévia lado a lado; ← → trocam de volume. */
    var cheia = $('ex-cheia');
    if (raiz.requestFullscreen) {
        cheia.hidden = false;
        cheia.addEventListener('click', function () {
            if (document.fullscreenElement) { document.exitFullscreen(); }
            else { raiz.requestFullscreen().catch(function () { window.alert('Este navegador não permitiu a tela cheia.'); }); }
        });
        document.addEventListener('fullscreenchange', function () {
            var ligada = document.fullscreenElement === raiz;
            cheia.textContent = ligada ? 'Sair da tela cheia' : 'Tela cheia';
            cheia.setAttribute('aria-pressed', ligada ? 'true' : 'false');
            desenhar();
        });
        document.addEventListener('keydown', function (e) {
            if (document.fullscreenElement !== raiz) { return; }
            if (e.target.closest && (e.target.closest('#ex-lista') || /INPUT|SELECT|TEXTAREA/.test(e.target.tagName))) { return; }
            if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') { e.preventDefault(); ativar(EX.act + (e.key === 'ArrowRight' ? 1 : -1), true); }
        });
    }
    if (window.ResizeObserver) { new ResizeObserver(function () { desenhar(); }).observe($('ex-lista')); }

    atualizar(true);
})();
