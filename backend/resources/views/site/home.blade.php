{{-- Site público (landing) do Acervium, em "/" para quem não está conectado.
     A busca é de demonstração: 12 documentos fictícios em public/js/site.js, sem acesso ao acervo real. --}}
@extends('layouts.site')

@section('conteudo')
<section class="hero escuro" id="inicio">
  <div class="wrap">
    <div>
      <h1>O arquivo da prefeitura, encontrado em segundos.</h1>
      <p class="lead">O Acervium digitaliza o acervo em papel, certifica cada página pelo Decreto 10.278/2020 e organiza tudo por secretaria, processo e volume. Qualquer palavra escrita em qualquer página vira busca.</p>
      <div class="actions">
        <a class="btn btn-main" href="#contato">Pedir proposta para o meu município</a>
        <a class="btn btn-ghost" href="#como-funciona">Ver como funciona</a>
      </div>
      <p class="fine">Experimente a busca: os documentos são de demonstração.</p>
    </div>

    <div class="finder claro" role="search">
      <div class="finder-head"><span><b>Acervo municipal</b> de demonstração</span><span id="count-all"></span></div>
      <form id="qform">
        <label for="q">Buscar no texto de todas as páginas</label>
        <div class="qrow"><input id="q" type="search" autocomplete="off" value="merenda escolar"></div>
      </form>
      <div class="chips" aria-label="Sugestões de busca">
        <button type="button">licença ambiental</button>
        <button type="button">folha de pagamento 2018</button>
        <button type="button">convênio</button>
        <button type="button">pavimentação</button>
      </div>
      <p class="meta" id="meta" aria-live="polite"></p>
      <ul class="results" id="results"></ul>
    </div>
  </div>
</section>

<div class="deliver">
  <ul class="wrap" aria-label="O que a prefeitura recebe">
    <li><strong>PDF/A pesquisável</strong>Formato de arquivamento de longo prazo, com o texto de cada página.</li>
    <li><strong>Assinatura ICP-Brasil</strong>Cada documento certificado, com o hash que prova a integridade.</li>
    <li><strong>13 metadados do Decreto</strong>Autor, data, tipo documental, prazo de guarda e os demais.</li>
    <li><strong>Guardado no Brasil</strong>Cópia principal e réplica em data centers no país.</li>
    <li><strong>Portal da transparência</strong>Pedidos da LAI respondidos com o documento certo.</li>
  </ul>
</div>

<section class="block" id="como-funciona">
  <div class="wrap">
    <div class="head">
      <h2>Da caixa-arquivo à busca, sem perder uma folha.</h2>
      <p>A equipe trabalha dentro da prefeitura ou retira as caixas com registro. Cada processo é escaneado inteiro e vira um único documento, e a contagem de folhas é conferida antes da certificação.</p>
    </div>
    <ol class="flow">
      <li><h3>Coleta</h3><p>As caixas saem do arquivo com etiqueta QR e registro de quem levou, quando e o que havia dentro.</p></li>
      <li><h3>Preparação</h3><p>Grampos, dobras e rasgos são tratados. Cada processo ganha uma capa com QR que separa um do outro.</p></li>
      <li><h3>Escaneamento</h3><p>Texto a 300 dpi, plantas e mapas a 600 dpi, sem compressão que perca informação.</p></li>
      <li><h3>OCR e indexação</h3><p>O texto de cada página é lido e o documento recebe secretaria, tipo, data e assunto.</p></li>
      <li><h3>Certificação</h3><p>Folhas declaradas e lidas são comparadas. Só então o volume é assinado e fica imutável.</p></li>
      <li><h3>Busca e devolução</h3><p>O acervo entra no ar para os servidores. O papel volta organizado, em caixa nova.</p></li>
    </ol>
  </div>
</section>

<section class="block org" id="organizacao">
  <div class="wrap">
    <div class="head">
      <h2>Organizado como a prefeitura já trabalha.</h2>
      <p>O processo continua sendo processo: o Acervium guarda cada um inteiro, dividido em volumes e peças, e mostra a página exata onde está o que você procurou.</p>
    </div>
    <div class="org-grid">
      <ol class="tree" aria-label="Exemplo de onde fica um documento">
        <li><span class="lvl">Órgão</span><span class="val">Prefeitura Municipal</span></li>
        <li><span class="lvl">Secretaria</span><span class="val">Secretaria Municipal de Educação</span></li>
        <li><span class="lvl">Série</span><span class="val">Contratos e aditivos</span></li>
        <li><span class="lvl">Processo</span><span class="val">Processo 0142/2019, merenda escolar</span></li>
        <li><span class="lvl">Volume</span><span class="val">Volume 2 de 3</span></li>
        <li><span class="lvl">Peça</span><span class="val">Nota de empenho</span></li>
        <li><span class="lvl">Página</span><span class="val">Folha 37</span></li>
      </ol>
      <div class="modes">
        <p>Na implantação, cada prefeitura escolhe como quer encontrar os documentos:</p>
        <div class="mode"><h3>Por pastas</h3><p>Secretaria, série e processo, como nas estantes do arquivo. Quem já conhece o arquivo físico se acha na hora.</p></div>
        <div class="mode"><h3>Por metadados</h3><p>Filtros por tipo, ano, interessado e assunto, sem depender de onde o papel estava guardado.</p></div>
        <div class="mode rec"><h3>Híbrido<span class="tag">recomendado</span></h3><p>As pastas por secretaria e os filtros juntos. É o padrão que sugerimos para a maioria dos municípios.</p></div>
      </div>
    </div>
  </div>
</section>

<section class="block law escuro" id="seguranca-juridica">
  <div class="wrap">
    <div class="head">
      <h2>Feito para valer como o original.</h2>
      <p>Digitalizar não é só escanear. Para o documento digital ter o mesmo valor do papel, a lei exige requisitos de imagem, metadados e assinatura, e o descarte segue um rito próprio.</p>
    </div>
    <div class="law-list">
      <div><h3>Decreto 10.278/2020</h3><p>Resolução mínima, formato PDF/A, assinatura ICP-Brasil e os metadados obrigatórios para órgãos públicos.</p></div>
      <div><h3>Lei de Acesso à Informação</h3><p>Pedidos da Lei 12.527/2011 atendidos com o documento localizado em minutos, dentro do prazo legal.</p></div>
      <div><h3>LGPD</h3><p>Acesso por perfil, registro de quem abriu cada documento e dados pessoais protegidos no portal público.</p></div>
      <div><h3>Descarte só com rito</h3><p>O papel só é eliminado depois da Comissão de Avaliação, da listagem e do edital de ciência do CONARQ. Documento de valor histórico nunca é descartado.</p></div>
    </div>
  </div>
</section>

<section class="block" id="contratacao">
  <div class="wrap">
    <div class="head">
      <h2>Contratação pensada para o orçamento municipal.</h2>
      <p>O valor acompanha o porte do município e o tamanho do acervo. A proposta mostra cada item com referência de preços de editais publicados no PNCP.</p>
    </div>
    <div class="offer">
      <div><h3>Implantação</h3><p>Diagnóstico do acervo, plano de classificação, tabela de temporalidade e capacitação dos servidores.</p></div>
      <div><h3>Digitalização</h3><p>Cobrada por página certificada, com medição mensal do que foi entregue.</p></div>
      <div><h3>Assinatura</h3><p>Sistema com usuários ilimitados, armazenamento com réplica, portal LAI, suporte e atualizações.</p></div>
      <div><h3>Posto dedicado</h3><p>Quando o legado termina, um operador fica na prefeitura digitalizando os documentos novos.</p></div>
    </div>
    <div class="pilot">
      <p><strong>Comece por um piloto.</strong> Implantação e seis meses de sistema, num valor que cabe na dispensa por valor da Lei 14.133.</p>
      <a class="btn btn-main" href="#contato">Quero um piloto</a>
    </div>
  </div>
</section>

<section class="block sem-topo" id="perguntas">
  <div class="wrap">
    <h2 class="titulo-faq">Perguntas que os gestores fazem.</h2>
    <div class="faq">
      <details><summary>O papel é jogado fora depois da digitalização?</summary><p>Não automaticamente. O papel volta organizado ao arquivo. A eliminação só acontece se a prefeitura decidir, seguindo a tabela de temporalidade, a Comissão de Avaliação e o edital de ciência. Documentos de valor histórico ficam guardados para sempre.</p></details>
      <details><summary>Onde ficam os arquivos digitais?</summary><p>Em armazenamento de nuvem no Brasil, com uma cópia principal e uma réplica, e com proteção contra apagamento dos documentos certificados.</p></details>
      <details><summary>Quanto tempo leva para digitalizar o acervo?</summary><p>Depende do volume. Uma estação com um operador certifica cerca de 50 mil páginas por mês. O diagnóstico da implantação mede o acervo e define o prazo e o número de operadores.</p></details>
      <details><summary>Os servidores precisam saber informática?</summary><p>A busca funciona como um buscador comum. A capacitação, presencial, cobre busca, captura do dia a dia, pedidos da LAI e permissões.</p></details>
      <details><summary>E se o contrato terminar?</summary><p>Os documentos são da prefeitura. Ao fim do contrato, o acervo é entregue em PDF/A com os metadados, num formato que qualquer outro sistema consegue ler.</p></details>
    </div>
  </div>
</section>

<section class="block contact escuro" id="contato">
  <div class="wrap contact-grid">
    <div>
      <h2>Vamos medir o acervo do seu município.</h2>
      <p class="lead">Conte quem você é e o tamanho aproximado do arquivo. Respondemos com uma proposta e a data para o diagnóstico.</p>
    </div>
    <form class="cform claro" id="cform">
      <div><label for="f-nome">Nome</label><input id="f-nome" name="nome" required autocomplete="name"></div>
      <div><label for="f-cargo">Cargo</label><input id="f-cargo" name="cargo" autocomplete="organization-title"></div>
      <div><label for="f-orgao">Prefeitura ou órgão</label><input id="f-orgao" name="orgao" required autocomplete="organization"></div>
      <div><label for="f-uf">Estado</label><select id="f-uf" name="uf"><option value="">Selecione</option></select></div>
      <div><label for="f-email">E-mail</label><input id="f-email" name="email" type="email" required autocomplete="email"></div>
      <div><label for="f-tel">WhatsApp</label><input id="f-tel" name="tel" type="tel" autocomplete="tel"></div>
      <div class="full"><label for="f-acervo">Tamanho aproximado do arquivo</label>
        <select id="f-acervo" name="acervo"><option>Não sei ainda</option><option>Até 100 caixas</option><option>100 a 500 caixas</option><option>500 a 2.000 caixas</option><option>Mais de 2.000 caixas</option></select></div>
      <div class="full"><label for="f-msg">Mensagem (opcional)</label><textarea id="f-msg" name="msg" rows="3"></textarea></div>
      <div class="full"><button class="btn btn-main" type="submit">Enviar pedido de proposta</button></div>
      <p class="note full">O envio abre o seu e-mail com a mensagem pronta para contato@acervium.com.br.</p>
    </form>
  </div>
</section>
@endsection
