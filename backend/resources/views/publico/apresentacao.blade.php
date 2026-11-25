@extends('layouts.publico')

@section('titulo', 'Apresentação')

@section('conteudo')
<article>
    <h1>Acervium: acervo público digital para prefeituras</h1>
    <p class="resumo">
        O Acervium digitaliza documentos, organiza o arquivo público municipal e responde a pedidos de acesso
        à informação com prazo, registro e trilha de auditoria. É um sistema da WeZ Agência Digital para prefeituras do Maranhão.
    </p>

    <div class="acoes">
        <a class="botao" href="{{ route('entrar') }}">Entrar</a>
        <a href="{{ route('termos-lai') }}">Prazos e base legal da LAI</a>
    </div>

    <h2>Recursos</h2>
    <ul class="cartoes">
        <li class="cartao">
            <h3>Digitalização</h3>
            <p>Captura, conferência e certificação dos documentos, com PDF/A, hash de integridade e metadados obrigatórios.</p>
        </li>
        <li class="cartao">
            <h3>Acervo organizado</h3>
            <p>Fundo (secretaria), série documental, caixa e documento, com código público que não permite enumeração.</p>
        </li>
        <li class="cartao">
            <h3>Acesso à informação (LAI)</h3>
            <p>Pedidos com prazo de resposta, registro da decisão e fundamento legal para cada negativa.</p>
        </li>
        <li class="cartao">
            <h3>Auditoria</h3>
            <p>Trilha encadeada de consultas e alterações, com verificação de integridade pela gestão e pelo auditor externo.</p>
        </li>
        <li class="cartao">
            <h3>Níveis de sigilo</h3>
            <p>Documentos públicos, restritos e sigilosos. Cada perfil enxerga apenas o que a lei e a sua função permitem.</p>
        </li>
        <li class="cartao">
            <h3>Perfis de acesso</h3>
            <p>Gestora, comissão de avaliação, consulta, ouvidoria, operador de digitalização e auditor externo.</p>
        </li>
    </ul>

    <h2>Segurança e conformidade</h2>
    <div class="destaque">
        <ul>
            <li><strong>LGPD (Lei 13.709/2018):</strong> dados pessoais tratados com finalidade, minimização e registro de acessos. Veja a <a href="{{ route('privacidade') }}">política de privacidade</a>.</li>
            <li><strong>Decreto 10.278/2020:</strong> digitalização com 300 dpi para texto e 600 dpi para plantas, PDF/A, hash de integridade e assinatura ICP-Brasil.</li>
            <li><strong>Lei 12.527/2011 (LAI):</strong> prazo de 20 dias para resposta, prorrogável por mais 10, e graus de sigilo previstos em lei.</li>
            <li><strong>Lei 14.063/2020:</strong> assinaturas eletrônicas no setor público, nas modalidades que a lei admite.</li>
            <li><strong>Armazenamento no Brasil:</strong> armazenamento principal e réplica ficam somente no território nacional, ambos com retenção imutável (WORM).</li>
        </ul>
    </div>

    <h2>Contato</h2>
    <p>Dúvidas sobre o sistema ou sobre a implantação na sua prefeitura: <strong>[CONTATO A DEFINIR]</strong></p>
</article>
@endsection
