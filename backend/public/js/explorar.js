/* Explorador do acervo. Toda a exibição usa textContent: nada vindo da API vira HTML. */
(function () {
    'use strict';

    var estado = { pagina: 1, ultima: 1, total: 0, carregando: false };
    var $ = function (id) { return document.getElementById(id); };
    var cabecalho = { 'Accept': 'application/json' };

    function mensagem(texto) { $('mensagem').textContent = texto || ''; }

    function celula(texto) {
        var td = document.createElement('td');
        td.textContent = texto == null ? '' : String(texto);
        return td;
    }

    function rotuloNivel(nivel) {
        return { publico: 'Público', restrito: 'Restrito', sigiloso: 'Sigiloso' }[nivel] || nivel;
    }

    function montarLinha(doc) {
        var tr = document.createElement('tr');
        tr.tabIndex = 0;
        tr.setAttribute('role', 'button');
        tr.setAttribute('aria-label', 'Abrir ' + doc.titulo);
        tr.appendChild(celula(doc.codigo));
        tr.appendChild(celula(doc.titulo));
        tr.appendChild(celula(doc.ano));
        tr.appendChild(celula(rotuloNivel(doc.nivel_acesso)));
        var abrir = function () { abrirDetalhe(doc.codigo); };
        tr.addEventListener('click', abrir);
        tr.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); abrir(); }
        });
        return tr;
    }

    function parametros(pagina) {
        var p = new URLSearchParams();
        var q = $('q').value.trim();
        var fundo = $('fundo').value;
        var nivel = $('nivel').value;
        if (q) p.set('q', q);
        if (fundo) p.set('fundo', fundo);
        if (nivel) p.set('nivel', nivel);
        p.set('page', String(pagina));
        return p.toString();
    }

    function carregar(pagina) {
        if (estado.carregando) return;
        estado.carregando = true;
        mensagem('Carregando…');

        fetch('/api/documentos?' + parametros(pagina), { headers: cabecalho, credentials: 'same-origin' })
            .then(function (r) {
                if (r.status === 401) { window.location.href = '/entrar'; throw new Error('sessao'); }
                if (!r.ok) throw new Error('HTTP ' + r.status);
                return r.json();
            })
            .then(function (dados) {
                estado.pagina = dados.pagina;
                estado.ultima = dados.ultima_pagina;
                estado.total = dados.total;

                var corpo = $('resultados');
                corpo.textContent = '';
                if (dados.itens.length === 0) {
                    var tr = document.createElement('tr');
                    var td = celula('Nenhum documento com esses filtros.');
                    td.colSpan = 4;
                    tr.appendChild(td);
                    corpo.appendChild(tr);
                }
                dados.itens.forEach(function (doc) { corpo.appendChild(montarLinha(doc)); });

                $('resumo').textContent = dados.total.toLocaleString('pt-BR') + ' documentos disponíveis para o seu perfil.';
                $('pagina').textContent = 'Página ' + estado.pagina + ' de ' + estado.ultima;
                $('anterior').disabled = estado.pagina <= 1;
                $('proxima').disabled = estado.pagina >= estado.ultima;
                mensagem('');
            })
            .catch(function (erro) {
                if (erro.message !== 'sessao') mensagem('Não foi possível carregar a lista. Tente de novo.');
            })
            .then(function () { estado.carregando = false; });
    }

    function abrirDetalhe(codigo) {
        mensagem('Carregando documento…');
        fetch('/api/documentos/' + encodeURIComponent(codigo), { headers: cabecalho, credentials: 'same-origin' })
            .then(function (r) {
                if (r.status === 401) { window.location.href = '/entrar'; throw new Error('sessao'); }
                if (r.status === 404) { mensagem('Documento não encontrado.'); esconderDetalhe(); throw new Error('nao_encontrado'); }
                if (!r.ok) throw new Error('HTTP ' + r.status);
                return r.json();
            })
            .then(function (dados) { preencherDetalhe(dados.documento); mensagem(''); })
            .catch(function (erro) {
                if (erro.message !== 'sessao' && erro.message !== 'nao_encontrado') mensagem('Não foi possível abrir o documento.');
            });
    }

    function esconderDetalhe() {
        $('detalhe-campos').hidden = true;
        $('detalhe-vazio').hidden = false;
    }

    function preencherDetalhe(d) {
        var lista = $('detalhe-campos');
        lista.textContent = '';
        [
            ['Código', d.codigo],
            ['Título', d.titulo],
            ['Secretaria', d.fundo.nome],
            ['Tipo', d.tipo.nome],
            ['Classe', d.classe],
            ['Caixa', d.caixa],
            ['Ano', d.ano],
            ['Páginas', d.paginas],
            ['Acesso', rotuloNivel(d.nivel_acesso)],
            ['Dados pessoais', d.contem_dados_pessoais ? 'Sim' : 'Não'],
            ['Situação', d.situacao],
            ['Impressão digital (SHA-256)', d.hash_sha256 || '—']
        ].forEach(function (par) {
            var dt = document.createElement('dt');
            dt.textContent = par[0];
            var dd = document.createElement('dd');
            dd.textContent = par[1] == null ? '—' : String(par[1]);
            lista.appendChild(dt);
            lista.appendChild(dd);
        });
        $('detalhe-vazio').hidden = true;
        lista.hidden = false;
    }

    function carregarResumoUsuario() {
        fetch('/api/eu', { headers: cabecalho, credentials: 'same-origin' })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (eu) {
                if (eu) document.title = 'Acervo — ' + eu.papel + ' — Acervium';
            })
            .catch(function () { /* o título é só cosmético */ });
    }

    $('filtros').addEventListener('submit', function (e) {
        e.preventDefault();
        estado.pagina = 1;
        carregar(1);
    });
    $('anterior').addEventListener('click', function () { if (estado.pagina > 1) carregar(estado.pagina - 1); });
    $('proxima').addEventListener('click', function () { if (estado.pagina < estado.ultima) carregar(estado.pagina + 1); });

    carregarResumoUsuario();
    carregar(1);
})();
