/*
 * Leitor do processo: troca de folha sem recarregar o PDF (só muda a página do visor), texto do OCR da folha
 * buscado sob demanda com o termo em destaque, setas ← → e Tela cheia (Esc sai). Sem JavaScript, os botões
 * Anterior/Próxima e "Ir" funcionam como links comuns.
 */
(function () {
    'use strict';
    var raiz = document.getElementById('leitor');
    if (!raiz) { return; }
    var folhas = [];
    try { folhas = JSON.parse(raiz.getAttribute('data-folhas') || '[]'); } catch (e) { folhas = []; }
    var i = parseInt(raiz.getAttribute('data-indice'), 10) || 0;
    var pdf = raiz.getAttribute('data-pdf');
    var termo = (raiz.getAttribute('data-termo') || '').trim();
    var urlTexto = raiz.getAttribute('data-texto');
    var visor = document.getElementById('visor-pdf');
    var pos = document.getElementById('visor-pos');
    var ant = document.getElementById('fl-ant');
    var prox = document.getElementById('fl-prox');
    var tags = document.getElementById('visor-tags');
    var caixaTexto = document.getElementById('visor-texto');
    var texto = document.getElementById('ocr-texto');
    var cheia = document.getElementById('tela-cheia');
    var cache = {};

    var destacar = function (t) {
        var frag = document.createDocumentFragment();
        // Como a busca: sem diferença de maiúsculas e acentos ("licitacao" destaca "licitação"); sem palavras de ligação.
        var paradas = ['de', 'da', 'do', 'das', 'dos', 'e', 'a', 'o', 'as', 'os', 'em', 'no', 'na', 'para', 'por', 'com'];
        var semAcento = function (w) { return w.normalize ? w.normalize('NFD').replace(/[\u0300-\u036f]/g, '') : w; };
        var letras = { a: '[aáàâãä]', e: '[eéèêë]', i: '[iíìîï]', o: '[oóòôõö]', u: '[uúùûü]', c: '[cç]', n: '[nñ]' };
        var palavras = termo.toLowerCase().split(/\s+/).filter(function (w) { return w.length > 1 && paradas.indexOf(w) < 0; });
        if (!palavras.length) { frag.appendChild(document.createTextNode(t)); return frag; }
        var re = new RegExp('(' + palavras.map(function (w) {
            return semAcento(w).split('').map(function (ch) { return letras[ch] || ch.replace(/[.*+?^${}()|[\]\\\/]/g, '\\$&'); }).join('');
        }).join('|') + ')', 'gi');
        t.split(re).forEach(function (parte, k) {
            if (k % 2) { var m = document.createElement('mark'); m.textContent = parte; frag.appendChild(m); }
            else { frag.appendChild(document.createTextNode(parte)); }
        });
        return frag;
    };

    var carregarTexto = function () {
        if (!texto || !caixaTexto.open || !folhas[i]) { return; }
        var ordem = folhas[i].ordem;
        var mostrar = function (t) { texto.textContent = ''; texto.appendChild(destacar(t || '(sem texto nesta folha)')); };
        // A folha de assinaturas é gerada pelo sistema na versão assinada: não passou pelo OCR.
        if (folhas[i].assinaturas) { texto.textContent = 'Folha de assinaturas gerada pelo Acervium: não tem texto de OCR. Confira os dados pelo QR da folha.'; return; }
        if (cache[ordem] !== undefined) { mostrar(cache[ordem]); return; }
        texto.textContent = 'Carregando…';
        fetch(urlTexto.replace('__ORDEM__', ordem), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { if (!r.ok) { throw new Error(); } return r.json(); })
            .then(function (j) { cache[ordem] = j.texto || ''; if (folhas[i] && folhas[i].ordem === ordem) { mostrar(cache[ordem]); } })
            .catch(function () { texto.textContent = 'Não foi possível carregar o texto: tente de novo.'; });
    };

    var ir = function (novo, atualizarEndereco) {
        if (!folhas.length || novo < 0 || novo >= folhas.length) { return; }
        i = novo;
        var f = folhas[i];
        if (visor && pdf) { visor.src = pdf + '#page=' + f.ordem; }
        if (pos) {
            pos.textContent = '';
            var b = document.createElement('b');
            b.textContent = f.assinaturas ? f.rotulo : 'Folha ' + f.folha + (f.lado === 'verso' ? ' verso' : '');
            pos.appendChild(b);
            pos.appendChild(document.createTextNode(' · página ' + f.ordem + ' do PDF · ' + (i + 1) + ' de ' + folhas.length));
        }
        if (ant) { ant.setAttribute('aria-disabled', i === 0 ? 'true' : 'false'); }
        if (prox) { prox.setAttribute('aria-disabled', i >= folhas.length - 1 ? 'true' : 'false'); }
        if (tags) {
            tags.textContent = '';
            if (f.conf !== null) {
                var s = document.createElement('span');
                s.className = 'selo ' + (f.conf < 0.9 ? 'atencao' : 'ok');
                s.textContent = 'OCR ' + Math.round(f.conf * 100) + '%';
                tags.appendChild(s);
            }
        }
        if (atualizarEndereco && window.history.replaceState) {
            var u = new URL(window.location.href);
            u.searchParams.set('folha', f.folha);
            window.history.replaceState(null, '', u.toString());
        }
        carregarTexto();
    };

    // Folha pelo número digitado ("12") ou pelo nome ("assinaturas", a folha de assinaturas da versão assinada).
    var porFolha = function (valor) {
        var texto = String(valor).trim().toLowerCase();
        var numero = parseInt(texto, 10);
        for (var k = 0; k < folhas.length; k++) {
            if (String(folhas[k].folha) === texto || (/^\d+$/.test(texto) && folhas[k].folha === numero)) { return k; }
        }
        return -1;
    };

    if (ant) { ant.addEventListener('click', function (e) { e.preventDefault(); ir(i - 1, true); }); }
    if (prox) { prox.addEventListener('click', function (e) { e.preventDefault(); ir(i + 1, true); }); }
    var form = document.getElementById('ir-folha');
    if (form) {
        form.addEventListener('submit', function (e) {
            var k = porFolha(document.getElementById('folha').value);
            if (k >= 0) { e.preventDefault(); ir(k, true); }
        });
    }
    document.querySelectorAll('[data-ir-folha]').forEach(function (a) {
        a.addEventListener('click', function (e) {
            var k = porFolha(a.getAttribute('data-ir-folha'));
            if (k >= 0) { e.preventDefault(); ir(k, true); }
        });
    });
    if (caixaTexto) { caixaTexto.addEventListener('toggle', carregarTexto); }

    document.addEventListener('keydown', function (e) {
        var alvo = e.target && e.target.tagName;
        if (/INPUT|SELECT|TEXTAREA/.test(alvo || '')) { return; }
        if (e.key === 'ArrowRight') { e.preventDefault(); ir(i + 1, true); }
        if (e.key === 'ArrowLeft') { e.preventDefault(); ir(i - 1, true); }
    });

    // Tela cheia: a área do leitor ocupa a tela, sem menu, com estrutura, visor e metadados lado a lado.
    if (cheia && raiz.requestFullscreen) {
        cheia.hidden = false;
        var marcar = function () {
            var ligada = document.fullscreenElement === raiz;
            cheia.textContent = ligada ? 'Sair da tela cheia' : 'Tela cheia';
            cheia.setAttribute('aria-pressed', ligada ? 'true' : 'false');
        };
        cheia.addEventListener('click', function () {
            if (document.fullscreenElement) { document.exitFullscreen(); }
            else { raiz.requestFullscreen().catch(function () { window.alert('Este navegador não permitiu a tela cheia.'); }); }
        });
        document.addEventListener('fullscreenchange', marcar);
    }

    ir(i, false);
})();
