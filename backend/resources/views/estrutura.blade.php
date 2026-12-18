@extends('layouts.app')

@section('titulo', 'Estrutura do acervo')

@php($destinacoes = ['guarda_permanente' => 'Guarda permanente', 'eliminacao' => 'Eliminação'])

@section('conteudo')
<section class="usuarios" aria-labelledby="t-estrutura">
    <h1 id="t-estrutura">Estrutura do acervo</h1>
    <p class="ajuda">Fundos (secretarias ou unidades produtoras) e o plano de classificação com a tabela de temporalidade. É o que se escolhe ao enviar documentos.</p>

    @if (session('status'))<p class="aviso ok" role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())
        <div class="aviso" role="alert"><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    {{-- Fundos --}}
    <section class="cartao" aria-labelledby="t-fundos">
        <div class="cartao-cab"><div><h2 id="t-fundos">Fundos</h2><p>Quem produziu os documentos. Ex.: a própria entidade, ou cada secretaria.</p></div></div>
        <div class="tabela-rolavel">
            <table class="tabela">
                <thead><tr><th scope="col">Sigla</th><th scope="col">Nome</th><th scope="col">Nome curto</th><th scope="col">Situação</th><th scope="col" class="num">Dossiês</th><th scope="col"><span class="sr">Ação</span></th></tr></thead>
                <tbody>
                @forelse ($fundos as $f)
                    <tr><th scope="row">{{ $f->sigla }}</th><td>{{ $f->nome }}</td><td>{{ $f->nome_curto }}</td>
                        <td><span class="selo {{ $f->ativa ? 'ok' : '' }}">{{ $f->ativa ? 'Ativo' : 'Inativo' }}</span></td>
                        <td class="num">{{ $f->dossies_count }}</td>
                        <td><a href="{{ route('estrutura', ['fundo' => $f->id]) }}#form-fundo">Editar<span class="sr"> {{ $f->sigla }}</span></a></td></tr>
                @empty
                    <tr><td colspan="6" class="vazio">Nenhum fundo cadastrado. Cadastre o primeiro abaixo.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>

        @php($ef = $editarFundo)
        <form id="form-fundo" class="cartao-corpo" method="post" action="{{ $ef ? route('estrutura.fundo.atualizar', $ef) : route('estrutura.fundo.salvar') }}">
            @csrf
            @if ($ef) @method('PUT') @endif
            <h3>{{ $ef ? 'Editar fundo '.$ef->sigla : 'Novo fundo' }}</h3>
            <div class="grade2">
                <div class="campo"><label for="f-sigla">Sigla</label><input id="f-sigla" name="sigla" value="{{ old('sigla', $ef?->sigla) }}" required maxlength="12" @if ($ef && $ef->dossies_count) readonly @endif></div>
                <div class="campo"><label for="f-nome">Nome</label><input id="f-nome" name="nome" value="{{ old('nome', $ef?->nome) }}" required maxlength="180"></div>
                <div class="campo"><label for="f-curto">Nome curto</label><input id="f-curto" name="nome_curto" value="{{ old('nome_curto', $ef?->nome_curto) }}" maxlength="80"></div>
                @if ($ef)<div class="campo"><label class="marcar"><input type="checkbox" name="ativa" value="1" @checked(old('ativa', $ef->ativa))> Ativo (aparece no envio de documentos)</label></div>@endif
            </div>
            <p><button type="submit" class="btn btn-primario">{{ $ef ? 'Salvar fundo' : 'Cadastrar fundo' }}</button> @if ($ef)<a href="{{ route('estrutura') }}">Cancelar</a>@endif</p>
        </form>
    </section>

    {{-- Classes --}}
    <section class="cartao" aria-labelledby="t-classes">
        <div class="cartao-cab"><div><h2 id="t-classes">Plano de classificação e tabela de temporalidade</h2><p>Cada documento enviado é classificado numa destas classes. Classe já usada só muda o nome.</p></div></div>
        <div class="tabela-rolavel">
            <table class="tabela">
                <thead><tr><th scope="col">Código</th><th scope="col">Nome</th><th scope="col">Superior</th><th scope="col">Prazo</th><th scope="col">Destinação</th><th scope="col" class="num">Dossiês</th><th scope="col"><span class="sr">Ação</span></th></tr></thead>
                <tbody>
                @forelse ($classes as $c)
                    <tr><th scope="row">{{ $c->codigo }}</th><td>{{ $c->nome }}@if ($c->valor_historico) <span class="selo">Valor histórico</span>@endif</td>
                        <td>{{ $c->pai?->codigo ?? '—' }}</td>
                        <td>{{ \App\Servicos\Captura\CapturaWeb::prazoGuarda($c) }}</td>
                        <td>{{ $destinacoes[$c->destinacao] ?? $c->destinacao }}</td>
                        <td class="num">{{ $c->dossies_count }}</td>
                        <td><a href="{{ route('estrutura', ['classe' => $c->id]) }}#form-classe">Editar<span class="sr"> {{ $c->codigo }}</span></a></td></tr>
                @empty
                    <tr><td colspan="7" class="vazio">Nenhuma classe cadastrada. Cadastre abaixo ou importe a planilha da tabela de temporalidade.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>

        @php($ec = $editarClasse)
        @php($travada = $ec && $ec->dossies_count > 0)
        <form id="form-classe" class="cartao-corpo separado" method="post" action="{{ $ec ? route('estrutura.classe.atualizar', $ec) : route('estrutura.classe.salvar') }}">
            @csrf
            @if ($ec) @method('PUT') @endif
            <h3>{{ $ec ? 'Editar classe '.$ec->codigo : 'Nova classe' }}</h3>
            @if ($travada)<p class="ajuda">Esta classe já classifica dossiês: só o nome pode mudar.</p>@endif
            <div class="grade2">
                <div class="campo"><label for="c-codigo">Código</label><input id="c-codigo" name="codigo" value="{{ old('codigo', $ec?->codigo) }}" required maxlength="20" placeholder="020.4" @disabled($travada)></div>
                <div class="campo"><label for="c-nome">Nome</label><input id="c-nome" name="nome" value="{{ old('nome', $ec?->nome) }}" required maxlength="160"></div>
                <div class="campo"><label for="c-pai">Classe superior (código)</label><input id="c-pai" name="pai" value="{{ old('pai', $ec?->pai?->codigo) }}" maxlength="20" placeholder="020" @disabled($travada)></div>
                <div class="campo"><label for="c-dest">Destinação</label><select id="c-dest" name="destinacao" @disabled($travada)>@foreach ($destinacoes as $k => $r)<option value="{{ $k }}" @selected(old('destinacao', $ec?->destinacao) === $k)>{{ $r }}</option>@endforeach</select></div>
                <div class="campo"><label for="c-corr">Anos na fase corrente</label><input id="c-corr" name="prazo_corrente_anos" type="number" min="0" max="200" value="{{ old('prazo_corrente_anos', $ec?->prazo_corrente_anos) }}" @disabled($travada)></div>
                <div class="campo"><label for="c-int">Anos na fase intermediária</label><input id="c-int" name="prazo_intermediario_anos" type="number" min="0" max="200" value="{{ old('prazo_intermediario_anos', $ec?->prazo_intermediario_anos) }}" @disabled($travada)></div>
                <div class="campo"><label for="c-ev">Contados a partir de</label><input id="c-ev" name="evento_contagem" value="{{ old('evento_contagem', $ec?->evento_contagem) }}" maxlength="120" placeholder="aprovação das contas pelo TCE" @disabled($travada)></div>
                <div class="campo"><label for="c-desc">Prazo como está na tabela</label><input id="c-desc" name="prazo_descricao" value="{{ old('prazo_descricao', $ec?->prazo_descricao) }}" maxlength="120" placeholder="5 anos + 47 anos" @disabled($travada)></div>
                <div class="campo"><label class="marcar"><input type="checkbox" name="valor_historico" value="1" @checked(old('valor_historico', $ec?->valor_historico)) @disabled($travada)> Tem valor histórico</label></div>
            </div>
            <p><button type="submit" class="btn btn-primario">{{ $ec ? 'Salvar classe' : 'Cadastrar classe' }}</button> @if ($ec)<a href="{{ route('estrutura') }}">Cancelar</a>@endif</p>
        </form>

        <form class="cartao-corpo separado" method="post" action="{{ route('estrutura.classes.importar') }}" enctype="multipart/form-data">
            @csrf
            <h3>Importar planilha (CSV)</h3>
            <p class="ajuda">Uma classe por linha, com o cabeçalho <code>codigo;nome;pai;corrente;intermediario;evento;prazo;destinacao;historico</code>. Destinação: <code>eliminacao</code> ou <code>guarda permanente</code>; histórico: <code>sim</code> ou <code>não</code>. Com qualquer erro, nada é importado; código que já existe fica como está.</p>
            <div class="campo"><label for="planilha">Arquivo CSV</label><input id="planilha" name="planilha" type="file" accept=".csv,text/csv" required></div>
            <p><button type="submit" class="btn btn-secundario">Importar classes</button></p>
        </form>
    </section>
</section>
@endsection
