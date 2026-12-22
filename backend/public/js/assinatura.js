// Assinatura por toque no leitor: quadro para desenhar (dedo, caneta ou mouse), senha e confirmação.
// O desenho vai como PNG (data URL) no campo oculto "desenho"; o servidor confere senha, formato e tamanho.
(function () {
    'use strict';
    var abrir = document.getElementById('assin-abrir');
    var janela = document.getElementById('assin-janela');
    var quadro = document.getElementById('assin-quadro');
    if (!abrir || !janela || !quadro || typeof janela.showModal !== 'function') return;

    var form = document.getElementById('assin-form');
    var campo = document.getElementById('assin-desenho');
    var erro = document.getElementById('assin-erro');
    var confirmar = document.getElementById('assin-confirmar');
    var ctx = quadro.getContext('2d');
    var desenhando = false;
    var tracos = 0;
    var anterior = null;

    function limpar() {
        ctx.clearRect(0, 0, quadro.width, quadro.height);
        tracos = 0;
        erro.hidden = true;
    }

    // Converte a posição do ponteiro para a escala interna do quadro (900 x 300), seja qual for o tamanho na tela.
    function ponto(ev) {
        var r = quadro.getBoundingClientRect();
        return { x: (ev.clientX - r.left) * quadro.width / r.width, y: (ev.clientY - r.top) * quadro.height / r.height };
    }

    function linha(de, ate, pressao) {
        ctx.strokeStyle = '#0b2a4a';
        ctx.lineCap = 'round';
        ctx.lineJoin = 'round';
        ctx.lineWidth = 3 + 3 * (pressao || 0.5);
        ctx.beginPath();
        ctx.moveTo(de.x, de.y);
        ctx.lineTo(ate.x, ate.y);
        ctx.stroke();
    }

    quadro.addEventListener('pointerdown', function (ev) {
        ev.preventDefault();
        quadro.setPointerCapture(ev.pointerId);
        desenhando = true;
        anterior = ponto(ev);
        linha(anterior, { x: anterior.x + 0.1, y: anterior.y + 0.1 }, ev.pressure);
        tracos++;
        erro.hidden = true;
    });
    quadro.addEventListener('pointermove', function (ev) {
        if (!desenhando) return;
        ev.preventDefault();
        var eventos = typeof ev.getCoalescedEvents === 'function' ? ev.getCoalescedEvents() : [ev];
        if (!eventos.length) eventos = [ev];
        eventos.forEach(function (e) {
            var p = ponto(e);
            linha(anterior, p, e.pressure);
            anterior = p;
        });
    });
    ['pointerup', 'pointercancel', 'pointerleave'].forEach(function (tipo) {
        quadro.addEventListener(tipo, function () { desenhando = false; anterior = null; });
    });

    abrir.hidden = false;
    abrir.addEventListener('click', function () { limpar(); janela.showModal(); });
    document.getElementById('assin-limpar').addEventListener('click', limpar);
    document.getElementById('assin-cancelar').addEventListener('click', function () { janela.close(); });

    form.addEventListener('submit', function (ev) {
        if (tracos === 0) {
            ev.preventDefault();
            erro.textContent = 'Desenhe sua assinatura no quadro antes de confirmar.';
            erro.hidden = false;
            return;
        }
        campo.value = quadro.toDataURL('image/png');
        confirmar.disabled = true;
        confirmar.textContent = 'Gerando a versão assinada…';
    });
})();
