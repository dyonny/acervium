@extends('layouts.publico')

@section('titulo', 'Apresentação')
@section('migalhas', 'Acervium · Acervo público digital')
@section('cabecalho', 'Acervium: acervo público digital para prefeituras')
@section('acoes')<a class="btn btn-destaque" href="{{ route('entrar') }}">@include('plataforma._icone', ['i' => 'entrar']) Entrar</a>@endsection

@section('conteudo')
<section class="pub-heroi" aria-labelledby="heroi-titulo">
    <div>
        <h2 id="heroi-titulo">O arquivo da prefeitura, digital, organizado e aberto ao cidadão</h2>
        <p>
            O Acervium digitaliza documentos, organiza o arquivo público municipal e responde a pedidos de acesso
            à informação com prazo, registro e trilha de auditoria. É um sistema da WeZ Agência Digital para prefeituras do Maranhão.
        </p>
        <div class="acoes">
            <a class="btn btn-destaque" href="{{ route('transparencia') }}">@include('plataforma._icone', ['i' => 'transparencia']) Portal da transparência</a>
            <a class="btn btn-secundario" href="{{ route('termos-lai') }}">Prazos e base legal da LAI</a>
        </div>
    </div>
    <img src="{{ asset('img/acervium-simbolo.png') }}" alt="" width="96" height="96">
</section>

<h2 class="titulo-secao">Recursos</h2>
<ul class="recursos">
    <li><span class="ico">@include('plataforma._icone', ['i' => 'paginas'])</span><h3>Digitalização</h3><p>Captura, conferência e certificação dos documentos, com PDF/A, hash de integridade e metadados obrigatórios.</p></li>
    <li><span class="ico">@include('plataforma._icone', ['i' => 'armazenamento'])</span><h3>Acervo organizado</h3><p>Fundo (secretaria), série documental, caixa e documento, com código público que não permite enumeração.</p></li>
    <li><span class="ico">@include('plataforma._icone', ['i' => 'lai'])</span><h3>Acesso à informação (LAI)</h3><p>Pedidos com prazo de resposta, registro da decisão e fundamento legal para cada negativa.</p></li>
    <li><span class="ico">@include('plataforma._icone', ['i' => 'escudo'])</span><h3>Auditoria</h3><p>Trilha encadeada de consultas e alterações, com verificação de integridade pela gestão e pelo auditor externo.</p></li>
    <li><span class="ico">@include('plataforma._icone', ['i' => 'privacidade'])</span><h3>Níveis de sigilo</h3><p>Documentos públicos, restritos e sigilosos. Cada perfil enxerga apenas o que a lei e a sua função permitem.</p></li>
    <li><span class="ico">@include('plataforma._icone', ['i' => 'usuarios'])</span><h3>Perfis de acesso</h3><p>Gestora, comissão de avaliação, consulta, ouvidoria, operador de digitalização e auditor externo.</p></li>
</ul>

<section class="cartao" aria-labelledby="conformidade">
    <div class="cartao-cab"><div><h2 id="conformidade">Segurança e conformidade</h2><p>As leis que o Acervium segue, e como.</p></div></div>
    <ul class="lista-lei">
        <li><b>LGPD (Lei 13.709/2018)</b><span>Dados pessoais tratados com finalidade, minimização e registro de acessos. Veja a <a href="{{ route('privacidade') }}">política de privacidade</a>.</span></li>
        <li><b>Decreto 10.278/2020</b><span>Digitalização com 300 dpi para texto e 600 dpi para plantas, PDF/A, hash de integridade e assinatura ICP-Brasil.</span></li>
        <li><b>Lei 12.527/2011 (LAI)</b><span>Prazo de 20 dias para resposta, prorrogável por mais 10, e graus de sigilo previstos em lei.</span></li>
        <li><b>Lei 14.063/2020</b><span>Assinaturas eletrônicas no setor público, nas modalidades que a lei admite.</span></li>
        <li><b>Armazenamento no Brasil</b><span>Armazenamento principal e réplica ficam somente no território nacional, ambos com retenção imutável (WORM).</span></li>
    </ul>
</section>

<section class="cartao" aria-labelledby="contato">
    <div class="cartao-cab"><h2 id="contato">Contato</h2></div>
    <div class="cartao-corpo"><p>Dúvidas sobre o sistema ou sobre a implantação na sua prefeitura: <strong>[CONTATO A DEFINIR]</strong></p></div>
</section>
@endsection
