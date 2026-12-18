// Olho de mostrar/ocultar a senha. Botão com data-mostrar-senha="<id do campo>"; nasce escondido (hidden) e só
// aparece com este script. Ao enviar o formulário a senha volta a ficar oculta (o navegador não a guarda como texto).
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-mostrar-senha]').forEach(function (botao) {
        var campo = document.getElementById(botao.getAttribute('data-mostrar-senha'));
        if (!campo) {
            return;
        }
        botao.hidden = false;
        botao.addEventListener('click', function () {
            var mostrar = campo.type === 'password';
            campo.type = mostrar ? 'text' : 'password';
            botao.setAttribute('aria-pressed', mostrar ? 'true' : 'false');
            var rotulo = mostrar ? 'Ocultar senha' : 'Mostrar senha';
            botao.setAttribute('aria-label', rotulo);
            botao.title = rotulo;
            campo.focus();
        });
        if (campo.form) {
            campo.form.addEventListener('submit', function () {
                campo.type = 'password';
            });
        }
    });
});
