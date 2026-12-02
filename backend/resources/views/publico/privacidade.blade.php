@extends('layouts.publico')

@section('titulo', 'Política de privacidade')
@section('migalhas', 'Acervium · Acesso à informação')

@section('conteudo')
<div class="pub-leitura">
    <p class="aviso nota" role="note">
        <span><strong>Modelo a ser validado pela assessoria jurídica da prefeitura</strong> antes de publicação. O texto
        descreve como o Acervium trata dados pessoais, em linguagem simples, e não substitui a análise jurídica.</span>
    </p>

    <section class="cartao" aria-labelledby="quem">
        <div class="cartao-cab"><h2 id="quem">Quem trata os dados</h2></div>
        <div class="cartao-corpo"><p>
            O controlador é a prefeitura municipal que contratou o Acervium. A WeZ Agência Digital opera o sistema
            como operadora, seguindo as instruções da prefeitura.
        </p></div>
    </section>

    <section class="cartao" aria-labelledby="dados">
        <div class="cartao-cab"><h2 id="dados">Dados pessoais que tratamos</h2></div>
        <div class="cartao-corpo"><ul>
            <li><strong>Dados de quem usa o sistema:</strong> nome, e-mail institucional, perfil de acesso e secretaria.</li>
            <li><strong>Registro de acessos:</strong> data e hora, ação realizada (login, consulta, visualização), endereço IP e tipo de navegador.</li>
            <li><strong>Dados presentes nos documentos do acervo:</strong> nomes, CPFs e outras informações que constem dos documentos digitalizados. Quando o documento contém dado pessoal, o acesso é restrito e a consulta fica registrada.</li>
        </ul></div>
    </section>

    <section class="cartao" aria-labelledby="base">
        <div class="cartao-cab"><h2 id="base">Base legal</h2></div>
        <div class="cartao-corpo"><p>
            O tratamento se apoia no <strong>art. 7º</strong> da LGPD, quando necessário ao cumprimento de obrigação legal
            ou regulatória, e no <strong>art. 23</strong>, que trata do tratamento pelo poder público para cumprir suas
            competências e atender ao interesse público, inclusive a transparência prevista na Lei 12.527/2011 (LAI).
        </p></div>
    </section>

    <section class="cartao" aria-labelledby="minimizacao">
        <div class="cartao-cab"><h2 id="minimizacao">Minimização e finalidade</h2></div>
        <div class="cartao-corpo"><p>
            Coletamos apenas o necessário para autenticar o usuário, registrar a trilha de auditoria e atender pedidos
            de acesso à informação. Não usamos dados pessoais para publicidade.
        </p></div>
    </section>

    <section class="cartao" id="pedidos-de-proposta" aria-labelledby="proposta">
        <div class="cartao-cab"><h2 id="proposta">Pedidos de proposta pelo site <span class="plano essencial">RASCUNHO</span></h2></div>
        <div class="cartao-corpo">
            <p class="aviso nota" role="note"><span><strong>Rascunho:</strong> texto a ser revisado pela assessoria jurídica da WeZ antes de o site ir ao ar.</span></p>
            <p>Quando você pede uma proposta pelo formulário do site, a <strong>WeZ Agência Digital</strong> é a controladora desses dados.</p>
            <ul>
                <li><strong>O que guardamos:</strong> nome, cargo, prefeitura ou órgão, estado, e-mail, WhatsApp, tamanho aproximado do arquivo, a mensagem e a data em que você concordou com este uso.</li>
                <li><strong>O que não guardamos:</strong> o endereço IP. Ele é usado só para limitar o número de envios por hora, de forma cifrada, e é descartado em até uma hora.</li>
                <li><strong>Para que usamos:</strong> responder ao pedido, preparar a proposta e combinar o diagnóstico do acervo. Não usamos para publicidade e não vendemos nem repassamos os dados.</li>
                <li><strong>Base legal:</strong> o seu consentimento (art. 7º, I, da LGPD) e os procedimentos preliminares a um contrato (art. 7º, V).</li>
                <li><strong>Por quanto tempo:</strong> 2 anos depois do pedido; depois disso ele é apagado automaticamente. Você pode pedir a exclusão antes.</li>
                <li><strong>Seus direitos:</strong> você pode pedir acesso, correção ou exclusão dos dados, ou retirar o consentimento, pelo contato do encarregado abaixo.</li>
            </ul>
        </div>
    </section>

    <section class="cartao" id="estatisticas" aria-labelledby="estatisticas-titulo">
        <div class="cartao-cab"><h2 id="estatisticas-titulo">Estatísticas de visitas do site <span class="plano essencial">RASCUNHO</span></h2></div>
        <div class="cartao-corpo">
            <p>Nas páginas públicas do site (a página inicial, esta política, a apresentação, os prazos da LAI e o portal da
            transparência) usamos o <strong>Cloudflare Web Analytics</strong> para contar visitas e medir a velocidade das páginas,
            <strong>somente se você aceitar</strong> no aviso de cookies.</p>
            <ul>
                <li><strong>Sem cookies</strong> e sem identificar quem visita: os números são agregados (página vista, origem da visita, país, tipo de navegador e tempo de carregamento).</li>
                <li><strong>Não roda</strong> na tela de entrada nem nas telas de quem está conectado ao sistema.</li>
                <li>A Cloudflare também é a rede que entrega o site e o protege de ataques.</li>
            </ul>
        </div>
    </section>

    <section class="cartao" id="cookies" aria-labelledby="cookies-declaracao">
        <div class="cartao-cab"><h2 id="cookies-declaracao">Declaração de Cookies <span class="plano essencial">RASCUNHO</span></h2></div>
        <div class="cartao-corpo">
            <p>O site usa só os cookies abaixo. Nenhum serve para publicidade nem para identificar você em outros sites.</p>
            <ul>
                <li><strong>acervium-session</strong> (necessário): mantém a sua sessão enquanto você navega. Expira quando a sessão termina.</li>
                <li><strong>XSRF-TOKEN</strong> (necessário): protege o formulário de pedido de proposta e o login contra envio forjado. Expira com a sessão.</li>
                <li><strong>acervium_estatisticas</strong> (necessário): guarda a sua escolha no aviso de cookies, por 1 ano.</li>
            </ul>
            <p>As estatísticas de visitas (Cloudflare Web Analytics) não usam cookies e só funcionam se você aceitar.
            <button type="button" class="cookies-reabrir" data-cookies="abrir">Gerenciar cookies</button></p>
        </div>
    </section>

    <section class="cartao" aria-labelledby="direitos">
        <div class="cartao-cab"><h2 id="direitos">Seus direitos como titular</h2></div>
        <div class="cartao-corpo">
            <p>Nos termos do <strong>art. 18</strong> da LGPD, você pode pedir:</p>
            <ul>
                <li>confirmação de que tratamos seus dados e acesso a eles;</li>
                <li>correção de dados incompletos, inexatos ou desatualizados;</li>
                <li>anonimização, bloqueio ou eliminação de dados desnecessários ou tratados em desconformidade;</li>
                <li>informação sobre as entidades com as quais os dados foram compartilhados;</li>
                <li>revisão de decisões tomadas somente com base em tratamento automatizado, quando for o caso.</li>
            </ul>
        </div>
    </section>

    <section class="cartao" aria-labelledby="guarda">
        <div class="cartao-cab"><h2 id="guarda">Prazo de guarda</h2></div>
        <div class="cartao-corpo"><p>
            Os dados e os registros de acesso são guardados pelo prazo da tabela de temporalidade de cada série documental
            (Lei 8.159/1991) ou pelo tempo exigido pela lei. Os prazos concretos são definidos pela prefeitura.
        </p></div>
    </section>

    <section class="cartao" aria-labelledby="dpo">
        <div class="cartao-cab"><h2 id="dpo">Encarregado (DPO)</h2></div>
        <div class="cartao-corpo"><p>Para exercer seus direitos ou tirar dúvidas sobre dados pessoais: <strong>[CONTATO A DEFINIR]</strong></p></div>
    </section>
</div>
@endsection
