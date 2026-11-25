/* Acervium: página de auditoria. Todo texto vindo da API entra com textContent (nunca innerHTML). */
(function () {
    'use strict';

    var form = document.getElementById('filtros-auditoria');
    if (!form) {
        return;
    }

    var selAcao = document.getElementById('acao');
    var status = document.getElementById('status');
    var tentar = document.getElementById('tentar');
    var areaTabela = document.getElementById('area-tabela');
    var corpo = document.getElementById('corpo');
    var pagina = document.getElementById('pagina');
    var anterior = document.getElementById('anterior');
    var proxima = document.getElementById('proxima');
    var botaoVerificar = document.getElementById('verificar');

    var estado = { pagina: 1, ultima: 1, acao: '', ultimaOperacao: 'carregar' };

    var quando = new Intl.DateTimeFormat('pt-BR', {
        day: '2-digit', month: '2-digit', year: 'numeric',
        hour: '2-digit', minute: '2-digit', second: '2-digit'
    });

    function mostrarStatus(texto, comErro) {
        status.textContent = texto;
        tentar.hidden = !comErro;
    }

    function atualizarPaginacao() {
        pagina.textContent = 'Página ' + estado.pagina + ' de ' + estado.ultima;
        anterior.disabled = estado.pagina <= 1;
        proxima.disabled = estado.pagina >= estado.ultima;
    }

    function pedir(url) {
        return fetch(url, {
            method: 'GET',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' }
        }).then(function (resposta) {
            if (!resposta.ok) {
                throw new Error('HTTP ' + resposta.status);
            }
            return resposta.json();
        });
    }

    function celula(texto) {
        var td = document.createElement('td');
        td.textContent = texto;
        return td;
    }

    function desenharLinhas(itens) {
        corpo.textContent = '';
        itens.forEach(function (item) {
            var tr = document.createElement('tr');
            var data = item.registrado_em ? quando.format(new Date(item.registrado_em)) : '—';
            tr.appendChild(celula(data));
            tr.appendChild(celula(item.usuario || 'sistema'));
            tr.appendChild(celula(item.acao || ''));
            tr.appendChild(celula(item.alvo || '—'));
            tr.appendChild(celula(item.ip || '—'));
            corpo.appendChild(tr);
        });
    }

    function carregar() {
        estado.ultimaOperacao = 'carregar';
        areaTabela.setAttribute('aria-busy', 'true');
        mostrarStatus('Carregando…', false);

        var url = '/api/auditoria?page=' + estado.pagina;
        if (estado.acao) {
            url += '&acao=' + encodeURIComponent(estado.acao);
        }

        pedir(url)
            .then(function (dados) {
                estado.pagina = dados.pagina;
                estado.ultima = dados.ultima_pagina;
                desenharLinhas(dados.itens);
                atualizarPaginacao();

                if (dados.itens.length === 0) {
                    mostrarStatus('Nenhum evento com esse filtro.', false);
                } else {
                    mostrarStatus(dados.total + (dados.total === 1 ? ' evento encontrado.' : ' eventos encontrados.'), false);
                }
            })
            .catch(function () {
                corpo.textContent = '';
                mostrarStatus('Não foi possível carregar. Tente de novo.', true);
            })
            .then(function () {
                areaTabela.setAttribute('aria-busy', 'false');
            });
    }

    function verificar() {
        estado.ultimaOperacao = 'verificar';
        botaoVerificar.disabled = true;
        mostrarStatus('Verificando a integridade…', false);

        pedir('/api/auditoria/integridade')
            .then(function (dados) {
                if (dados.integra) {
                    mostrarStatus('A cadeia de auditoria está íntegra.', false);
                } else {
                    mostrarStatus('A cadeia foi alterada. O primeiro registro fora do lugar tem o número ' + dados.primeiro_invalido + '.', false);
                }
            })
            .catch(function () {
                mostrarStatus('Não foi possível verificar. Tente de novo.', true);
            })
            .then(function () {
                botaoVerificar.disabled = false;
            });
    }

    form.addEventListener('submit', function (evento) {
        evento.preventDefault();
        estado.acao = selAcao.value;
        estado.pagina = 1;
        carregar();
    });

    anterior.addEventListener('click', function () {
        estado.pagina = Math.max(1, estado.pagina - 1);
        carregar();
    });

    proxima.addEventListener('click', function () {
        estado.pagina = Math.min(estado.ultima, estado.pagina + 1);
        carregar();
    });

    botaoVerificar.addEventListener('click', verificar);

    tentar.addEventListener('click', function () {
        if (estado.ultimaOperacao === 'verificar') {
            verificar();
        } else {
            carregar();
        }
    });

    carregar();
})();
