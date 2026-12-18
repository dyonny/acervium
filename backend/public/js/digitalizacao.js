/*
 * Digitalização e Conferência.
 * - Envio: arrastar e soltar; cada PDF sobe numa requisição própria (o limite de 100 MB do Cloudflare vale por
 *   requisição), com a situação de cada arquivo na lista. Sem JavaScript, o formulário envia tudo junto.
 * - Enquanto houver arquivo no OCR, a página se atualiza sozinha a cada 20 s (se ninguém estiver digitando).
 * - Conferência: Enter passa para o próximo campo; Ctrl+Enter confirma.
 * - Formulários com data-confirmar pedem confirmação antes.
 * - Tela cheia: a página ocupa a tela; na tela cheia, a atualização troca só a esteira, sem recarregar.
 */
(function () {
    'use strict';

    document.querySelectorAll('form[data-confirmar]').forEach(function (f) {
        f.dataset.confirmaLigado = '1';
        f.addEventListener('submit', function (e) {
            if (!window.confirm(f.getAttribute('data-confirmar'))) { e.preventDefault(); }
        });
    });

    var form = document.getElementById('form-captura');
    if (form && window.fetch && window.FormData) {
        var input = document.getElementById('pdfs');
        var zona = document.getElementById('soltar');
        var lista = document.getElementById('envios');
        var botao = document.getElementById('btn-enviar');
        var maxMb = parseInt(form.getAttribute('data-max-mb'), 10) || 100;
        var maxArquivos = parseInt(form.getAttribute('data-max-arquivos'), 10) || 20;
        var enviando = false;

        var item = function (nome, texto, classe) {
            var li = document.createElement('li');
            var b = document.createElement('b');
            var s = document.createElement('span');
            b.textContent = nome;
            li.appendChild(b);
            li.appendChild(s);
            lista.appendChild(li);
            var mudar = function (t, c) { s.textContent = t; li.className = c || ''; };
            mudar(texto, classe);
            return mudar;
        };

        var mostrarEscolhidos = function () {
            lista.innerHTML = '';
            Array.prototype.forEach.call(input.files, function (f) {
                var mb = f.size / 1048576;
                item(f.name, mb > maxMb ? 'grande demais (' + mb.toFixed(1) + ' MB): o limite é ' + maxMb + ' MB; divida em volumes' : mb.toFixed(1) + ' MB, pronto para enviar', mb > maxMb ? 'erro' : '');
            });
        };

        ['dragenter', 'dragover'].forEach(function (ev) {
            zona.addEventListener(ev, function (e) { e.preventDefault(); zona.classList.add('sobre'); });
        });
        ['dragleave', 'drop'].forEach(function (ev) {
            zona.addEventListener(ev, function () { zona.classList.remove('sobre'); });
        });
        zona.addEventListener('drop', function (e) {
            e.preventDefault();
            if (e.dataTransfer && e.dataTransfer.files.length) {
                input.files = e.dataTransfer.files;
                mostrarEscolhidos();
            }
        });
        input.addEventListener('change', mostrarEscolhidos);

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            if (enviando) { return; }
            var arquivos = Array.prototype.slice.call(input.files);
            if (!arquivos.length) { input.click(); return; }
            if (arquivos.length > maxArquivos) {
                lista.innerHTML = '';
                item('Arquivos demais', 'escolha no máximo ' + maxArquivos + ' de cada vez', 'erro');
                return;
            }
            enviando = true;
            botao.disabled = true;
            lista.innerHTML = '';
            var base = new FormData(form);
            base.delete('pdfs[]');
            var certos = 0;
            var proximo = function (i) {
                if (i >= arquivos.length) {
                    botao.disabled = false;
                    enviando = false;
                    if (certos) { item('Pronto', 'atualizando a página…', 'ok'); setTimeout(function () { window.location.reload(); }, 1200); }
                    return;
                }
                var f = arquivos[i];
                if (f.size / 1048576 > maxMb) {
                    item(f.name, 'não enviado: grande demais; o limite é ' + maxMb + ' MB, divida em volumes', 'erro');
                    proximo(i + 1);
                    return;
                }
                var mudar = item(f.name, 'enviando…', 'andando');
                var dados = new FormData();
                base.forEach(function (v, k) { dados.append(k, v); });
                dados.append('pdfs[]', f, f.name);
                fetch(form.action, { method: 'POST', body: dados, credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                    .then(function (r) {
                        if (r.status === 419) { throw new Error('a sessão expirou: atualize a página e envie de novo'); }
                        if (r.status === 413) { throw new Error('arquivo grande demais para o servidor: divida em volumes'); }
                        return r.json().catch(function () { throw new Error('o servidor não respondeu (código ' + r.status + '): tente de novo'); });
                    })
                    .then(function (j) {
                        if (j.enviados && j.enviados.length) {
                            certos++;
                            mudar('enviado; o OCR vai ler' + (j.avisos && j.avisos.length ? ' (' + j.avisos.join(' ') + ')' : ''), 'ok');
                        } else {
                            var msgs = (j.erros && j.erros.length) ? j.erros : [];
                            if (!msgs.length && j.errors) { Object.keys(j.errors).forEach(function (k) { msgs = msgs.concat(j.errors[k]); }); }
                            mudar(msgs.join(' ') || j.message || 'não foi enviado', 'erro');
                        }
                    })
                    .catch(function (err) { mudar(err.message || 'falha de conexão: tente de novo', 'erro'); })
                    .then(function () { proximo(i + 1); });
            };
            proximo(0);
        });
    }

    /* Tela cheia: a página ocupa a tela toda, com as quatro etapas lado a lado. */
    var pagina = document.getElementById('digitalizacao');
    var cheia = document.getElementById('dig-cheia');
    var emTelaCheia = function () { return pagina && document.fullscreenElement === pagina; };
    if (pagina && cheia && pagina.requestFullscreen) {
        cheia.hidden = false;
        cheia.addEventListener('click', function () {
            if (document.fullscreenElement) { document.exitFullscreen(); }
            else { pagina.requestFullscreen().catch(function () { window.alert('Este navegador não permitiu a tela cheia.'); }); }
        });
        document.addEventListener('fullscreenchange', function () {
            var ligada = emTelaCheia();
            cheia.textContent = ligada ? 'Sair da tela cheia' : 'Tela cheia';
            cheia.setAttribute('aria-pressed', ligada ? 'true' : 'false');
        });
    }

    /*
     * Atualização automática enquanto o OCR lê. Recarregar a página tiraria da tela cheia,
     * então, na tela cheia, só a esteira é trocada pela versão nova, sem recarregar.
     */
    var atualizarEsteira = function () {
        return fetch(window.location.href, { credentials: 'same-origin', headers: { 'Accept': 'text/html' } })
            .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.text(); })
            .then(function (html) {
                var nova = new DOMParser().parseFromString(html, 'text/html');
                var esteiraNova = nova.querySelector('.esteira');
                var esteira = document.querySelector('.esteira');
                if (!esteiraNova || !esteira) { throw new Error('sem esteira'); }
                var abertos = Array.prototype.map.call(esteira.querySelectorAll('details[open] form'), function (f) { return f.getAttribute('action'); });
                esteiraNova.querySelectorAll('details form').forEach(function (f) {
                    if (abertos.indexOf(f.getAttribute('action')) >= 0) { f.closest('details').open = true; }
                });
                esteira.replaceWith(document.importNode(esteiraNova, true));
                pagina.querySelectorAll('form[data-confirmar]').forEach(function (f) {
                    if (f.dataset.confirmaLigado) { return; }
                    f.dataset.confirmaLigado = '1';
                    f.addEventListener('submit', function (e) {
                        if (!window.confirm(f.getAttribute('data-confirmar'))) { e.preventDefault(); }
                    });
                });
                var novaPagina = nova.getElementById('digitalizacao');
                return !!(novaPagina && novaPagina.hasAttribute('data-aguardando-ocr'));
            });
    };

    if (document.querySelector('[data-aguardando-ocr]')) {
        setTimeout(function recarregar() {
            var escolhidos = form && document.getElementById('pdfs').files.length;
            var digitando = document.activeElement && /INPUT|SELECT|TEXTAREA/.test(document.activeElement.tagName);
            if (escolhidos || digitando) { setTimeout(recarregar, 20000); return; }
            if (!emTelaCheia()) { window.location.reload(); return; }
            atualizarEsteira()
                .then(function (continua) { if (continua) { setTimeout(recarregar, 20000); } })
                .catch(function () { setTimeout(recarregar, 20000); });
        }, 20000);
    }

    var conf = document.getElementById('form-conferir');
    if (conf) {
        var campos = function () {
            return Array.prototype.filter.call(conf.querySelectorAll('input:not([type=hidden]), select'), function (c) { return c.offsetParent !== null && !c.disabled; });
        };
        conf.addEventListener('keydown', function (e) {
            if (e.key !== 'Enter' || e.target.tagName === 'BUTTON' || e.target.tagName === 'TEXTAREA' || e.ctrlKey || e.metaKey) { return; }
            e.preventDefault();
            var todos = campos();
            var i = todos.indexOf(e.target);
            if (i >= 0 && i < todos.length - 1) {
                todos[i + 1].focus();
            } else {
                conf.querySelector('button[type=submit]').focus();
            }
        });
        var primeiroVazio = campos().filter(function (c) { return c.tagName !== 'SELECT' && c.type !== 'checkbox' && !c.value; })[0];
        if (primeiroVazio && !document.querySelector('[role=alert]')) { primeiroVazio.focus(); }
    }
})();
