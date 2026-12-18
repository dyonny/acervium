/*
 * Tela cheia contínua: o navegador sai da tela cheia sempre que a página muda. Para dar para trocar de tela
 * (Acervo, Digitalização, leitor...) sem sair, a tela cheia vai para uma moldura com o sistema dentro: os cliques
 * trocam só a página de dentro, e a moldura continua na tela cheia.
 * - Fora da moldura, os botões [data-tela-cheia] abrem a moldura na página atual.
 * - Dentro dela, a página ganha a classe "tela-cheia" no <html> (cada tela usa o espaço a mais) e o botão vira
 *   "Sair da tela cheia". Esc também sai. Ao sair, a janela vai para a página em que você estava.
 */
(function () {
    'use strict';

    var raiz = document.documentElement;
    var dentro = false;
    try {
        dentro = window.self !== window.top && window.top.document.documentElement.classList.contains('moldura-ativa');
    } catch (e) {
        dentro = false;
    }
    if (dentro) { raiz.classList.add('tela-cheia'); }

    var abrir = function () {
        if (document.getElementById('moldura-tela-cheia')) { return; }
        var moldura = document.createElement('div');
        moldura.id = 'moldura-tela-cheia';
        var quadro = document.createElement('iframe');
        quadro.title = 'Acervium em tela cheia';
        quadro.setAttribute('allow', 'fullscreen');
        moldura.appendChild(quadro);
        raiz.classList.add('moldura-ativa');
        document.body.appendChild(moldura);

        var fechar = function () {
            raiz.classList.remove('moldura-ativa');
            if (moldura.parentNode) { moldura.parentNode.removeChild(moldura); }
        };
        var aoMudar = function () {
            if (document.fullscreenElement) { return; }
            document.removeEventListener('fullscreenchange', aoMudar);
            var destino = null;
            try { destino = quadro.contentWindow.location.href; } catch (e) { destino = null; }
            fechar();
            if (destino && destino !== 'about:blank' && destino !== window.location.href) { window.location.href = destino; }
        };

        moldura.requestFullscreen().then(function () {
            document.addEventListener('fullscreenchange', aoMudar);
            quadro.src = window.location.href;
            quadro.focus();
        }).catch(function () {
            fechar();
            window.alert('Este navegador não permitiu a tela cheia.');
        });
    };

    var sair = function () {
        try { window.top.document.exitFullscreen(); } catch (e) { /* a moldura já foi fechada */ }
    };

    var podeAbrir = !!raiz.requestFullscreen;
    document.querySelectorAll('[data-tela-cheia]').forEach(function (botao) {
        if (!dentro && !podeAbrir) { return; }
        botao.hidden = false;
        botao.textContent = dentro ? 'Sair da tela cheia' : 'Tela cheia';
        botao.setAttribute('aria-pressed', dentro ? 'true' : 'false');
        botao.addEventListener('click', function () { if (dentro) { sair(); } else { abrir(); } });
    });
})();
