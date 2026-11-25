@extends('layouts.publico')

@section('titulo', 'Política de privacidade')

@section('conteudo')
<article>
    <h1>Política de privacidade</h1>
    <p class="nota">
        <strong>Modelo a ser validado pela assessoria jurídica da prefeitura</strong> antes de publicação. O texto
        descreve como o Acervium trata dados pessoais, em linguagem simples, e não substitui a análise jurídica.
    </p>

    <h2>Quem trata os dados</h2>
    <p>
        O controlador é a prefeitura municipal que contratou o Acervium. A WeZ Agência Digital opera o sistema
        como operadora, seguindo as instruções da prefeitura.
    </p>

    <h2>Dados pessoais que tratamos</h2>
    <ul>
        <li><strong>Dados de quem usa o sistema:</strong> nome, e-mail institucional, perfil de acesso e secretaria.</li>
        <li><strong>Registro de acessos:</strong> data e hora, ação realizada (login, consulta, visualização), endereço IP e tipo de navegador.</li>
        <li><strong>Dados presentes nos documentos do acervo:</strong> nomes, CPFs e outras informações que constem dos documentos digitalizados. Quando o documento contém dado pessoal, o acesso é restrito e a consulta fica registrada.</li>
    </ul>

    <h2>Base legal</h2>
    <p>
        O tratamento se apoia no <strong>art. 7º</strong> da LGPD, quando necessário ao cumprimento de obrigação legal
        ou regulatória, e no <strong>art. 23</strong>, que trata do tratamento pelo poder público para cumprir suas
        competências e atender ao interesse público, inclusive a transparência prevista na Lei 12.527/2011 (LAI).
    </p>

    <h2>Minimização e finalidade</h2>
    <p>
        Coletamos apenas o necessário para autenticar o usuário, registrar a trilha de auditoria e atender pedidos
        de acesso à informação. Não usamos dados pessoais para publicidade.
    </p>

    <h2>Seus direitos como titular</h2>
    <p>Nos termos do <strong>art. 18</strong> da LGPD, você pode pedir:</p>
    <ul>
        <li>confirmação de que tratamos seus dados e acesso a eles;</li>
        <li>correção de dados incompletos, inexatos ou desatualizados;</li>
        <li>anonimização, bloqueio ou eliminação de dados desnecessários ou tratados em desconformidade;</li>
        <li>informação sobre as entidades com as quais os dados foram compartilhados;</li>
        <li>revisão de decisões tomadas somente com base em tratamento automatizado, quando for o caso.</li>
    </ul>

    <h2>Prazo de guarda</h2>
    <p>
        Os dados e os registros de acesso são guardados pelo prazo da tabela de temporalidade de cada série documental
        (Lei 8.159/1991) ou pelo tempo exigido pela lei. Os prazos concretos são definidos pela prefeitura.
    </p>

    <h2>Encarregado (DPO)</h2>
    <p>Para exercer seus direitos ou tirar dúvidas sobre dados pessoais: <strong>[CONTATO A DEFINIR]</strong></p>
</article>
@endsection
