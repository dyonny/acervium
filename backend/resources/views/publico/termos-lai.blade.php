@extends('layouts.publico')

@section('titulo', 'Prazos e base legal da LAI')

@section('conteudo')
<article>
    <h1>Prazos e base legal da LAI</h1>
    <p class="resumo">
        Como o Acervium responde a pedidos de acesso à informação, com base na Lei 12.527/2011 (Lei de Acesso à Informação).
    </p>

    <h2>Prazo de resposta</h2>
    <p>
        O órgão responde ao pedido em até <strong>20 dias</strong>, contados do recebimento. Esse prazo pode ser
        prorrogado <strong>por mais 10 dias</strong>, mediante justificativa expressa, nos termos do <strong>art. 11</strong> da LAI.
    </p>

    <h2>Graus de sigilo</h2>
    <p>
        Informações cujo sigilo seja imprescindível à segurança da sociedade ou do Estado podem ser classificadas
        em um dos graus abaixo. Os prazos máximos de restrição, contados da data de produção, estão no <strong>art. 24</strong>:
    </p>
    <div class="tabela-wrap">
        <table>
            <thead>
                <tr><th scope="col">Grau</th><th scope="col">Prazo máximo</th></tr>
            </thead>
            <tbody>
                <tr><td>Reservado</td><td>5 anos</td></tr>
                <tr><td>Secreto</td><td>15 anos</td></tr>
                <tr><td>Ultrassecreto</td><td>25 anos</td></tr>
            </tbody>
        </table>
    </div>
    <p>A classificação de cada informação deve ser fundamentada e registrada, e a aplicação municipal segue a regulamentação local.</p>

    <h2>Informação pessoal</h2>
    <p>
        Informações pessoais têm acesso restrito a agentes públicos legalmente autorizados e à própria pessoa a que se
        referem, pelo prazo máximo de <strong>100 anos</strong> a contar da data de produção, independentemente de classificação
        (<strong>art. 31</strong>).
    </p>

    <h2>O que pode ser negado, e com qual fundamento</h2>
    <p>
        Um pedido pode ser negado quando a informação está classificada em grau de sigilo, quando é informação pessoal
        protegida pelo art. 31, ou quando outra hipótese legal de sigilo se aplica. Toda negativa deve informar o
        fundamento legal. O requerente pode recorrer no prazo de <strong>10 dias</strong> (art. 15 da LAI).
    </p>

    <h2>Onde ver os seus dados</h2>
    <p>
        A política de tratamento de dados pessoais está em <a href="{{ route('privacidade') }}">Política de privacidade</a>.
        Este texto é informativo e não substitui a Lei 12.527/2011.
    </p>

    <h2>Contato para pedidos</h2>
    <p>Serviço de informação ao cidadão (SIC): <strong>[CONTATO A DEFINIR]</strong></p>
</article>
@endsection
