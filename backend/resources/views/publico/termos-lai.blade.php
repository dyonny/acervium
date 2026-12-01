@extends('layouts.publico')

@section('titulo', 'Prazos e base legal da LAI')
@section('migalhas', 'Acervium · Lei 12.527/2011 (Lei de Acesso à Informação)')

@section('conteudo')
<div class="pub-leitura">
    <p class="aviso info" role="note"><span>Como o Acervium responde a pedidos de acesso à informação, com base na Lei 12.527/2011 (Lei de Acesso à Informação).</span></p>

    <dl class="destaque-num">
        <div><dt>Prazo de resposta</dt><dd>20 <small>dias</small></dd></div>
        <div><dt>Prorrogação</dt><dd>+10 <small>dias</small></dd></div>
        <div><dt>Prazo para recurso</dt><dd>10 <small>dias</small></dd></div>
        <div><dt>Informação pessoal</dt><dd>100 <small>anos</small></dd></div>
    </dl>

    <section class="cartao" aria-labelledby="prazo">
        <div class="cartao-cab"><h2 id="prazo">Prazo de resposta</h2></div>
        <div class="cartao-corpo"><p>
            O órgão responde ao pedido em até <strong>20 dias</strong>, contados do recebimento. Esse prazo pode ser
            prorrogado <strong>por mais 10 dias</strong>, mediante justificativa expressa, nos termos do <strong>art. 11</strong> da LAI.
        </p></div>
    </section>

    <section class="cartao" aria-labelledby="graus">
        <div class="cartao-cab"><div><h2 id="graus">Graus de sigilo</h2><p>Prazos máximos de restrição, contados da data de produção (art. 24).</p></div></div>
        <div class="cartao-corpo"><p>
            Informações cujo sigilo seja imprescindível à segurança da sociedade ou do Estado podem ser classificadas
            em um dos graus abaixo.
        </p></div>
        <div class="tabela-rolavel">
            <table class="tabela">
                <thead>
                    <tr><th scope="col">Grau</th><th scope="col" class="num">Prazo máximo</th></tr>
                </thead>
                <tbody>
                    <tr><td><span class="selo">Reservado</span></td><td class="num">5 anos</td></tr>
                    <tr><td><span class="selo atencao">Secreto</span></td><td class="num">15 anos</td></tr>
                    <tr><td><span class="selo critico">Ultrassecreto</span></td><td class="num">25 anos</td></tr>
                </tbody>
            </table>
        </div>
        <div class="cartao-corpo"><p class="ajuda">A classificação de cada informação deve ser fundamentada e registrada, e a aplicação municipal segue a regulamentação local.</p></div>
    </section>

    <section class="cartao" aria-labelledby="pessoal">
        <div class="cartao-cab"><h2 id="pessoal">Informação pessoal</h2></div>
        <div class="cartao-corpo"><p>
            Informações pessoais têm acesso restrito a agentes públicos legalmente autorizados e à própria pessoa a que se
            referem, pelo prazo máximo de <strong>100 anos</strong> a contar da data de produção, independentemente de classificação
            (<strong>art. 31</strong>).
        </p></div>
    </section>

    <section class="cartao" aria-labelledby="negativa">
        <div class="cartao-cab"><h2 id="negativa">O que pode ser negado, e com qual fundamento</h2></div>
        <div class="cartao-corpo"><p>
            Um pedido pode ser negado quando a informação está classificada em grau de sigilo, quando é informação pessoal
            protegida pelo art. 31, ou quando outra hipótese legal de sigilo se aplica. Toda negativa deve informar o
            fundamento legal. O requerente pode recorrer no prazo de <strong>10 dias</strong> (art. 15 da LAI).
        </p></div>
    </section>

    <section class="cartao" aria-labelledby="seus-dados">
        <div class="cartao-cab"><h2 id="seus-dados">Onde ver os seus dados</h2></div>
        <div class="cartao-corpo"><p>
            A política de tratamento de dados pessoais está em <a href="{{ route('privacidade') }}">Política de privacidade</a>.
            Este texto é informativo e não substitui a Lei 12.527/2011.
        </p></div>
    </section>

    <section class="cartao" aria-labelledby="sic">
        <div class="cartao-cab"><h2 id="sic">Contato para pedidos</h2></div>
        <div class="cartao-corpo"><p>Serviço de informação ao cidadão (SIC): <strong>[CONTATO A DEFINIR]</strong></p></div>
    </section>
</div>
@endsection
