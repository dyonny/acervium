@extends('layouts.plataforma')

@section('titulo', $orgao->nome.' — Plataforma')
@section('cabecalho', $orgao->nome)
@section('migalhas')<a href="{{ route('plataforma') }}">Painel</a> › <a href="{{ route('plataforma') }}#clientes">Clientes</a> › {{ $orgao->sigla }}@endsection

@section('conteudo')
@php
    $gb = fn ($b) => $b === null ? '—' : number_format($b / 1073741824, 2, ',', '.').' GB';
    $num = fn ($n) => $n === null ? '—' : number_format($n, 0, ',', '.');
    $data = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d/m/Y') : '—';
    $pct = fn ($p) => 'pct-'.max(0, min(100, (int) (round(((float) $p) / 5) * 5)));
    $nivel = fn ($p) => $p === null ? '' : ($p >= 90 ? 'critico' : ($p >= 80 ? 'atencao' : ''));
    $oc = $resumo['ocupacao'];
    $situacaoSelo = ['ativo' => 'ok', 'implantacao' => 'marca', 'suspenso' => 'critico', 'encerramento' => 'atencao', 'encerrado' => ''];
    $impl = $resumo['implantacao'];
    $pctImpl = $impl['total'] ? $impl['feitas'] / $impl['total'] * 100 : 0;
    $pctPag = $resumo['franquia_paginas_mes'] ? min(100, $resumo['paginas_mes'] / $resumo['franquia_paginas_mes'] * 100) : 0;
@endphp

<section class="cartao" aria-label="Resumo do cliente">
    <div class="ficha-cab">
        <span class="sigla grande" aria-hidden="true">{{ mb_substr($orgao->sigla, 0, 5) }}</span>
        <div>
            <h2>{{ $orgao->nome_curto ?: $orgao->nome }}</h2>
            <div class="linha">
                <span class="selo {{ $situacaoSelo[$orgao->situacao] ?? '' }}">{{ $resumo['situacao_rotulo'] }}</span>
                <span class="plano {{ $resumo['plano'] ? \Illuminate\Support\Str::slug($resumo['plano']) : 'nenhum' }}">{{ $resumo['plano'] ?? 'Sem contrato vigente' }}</span>
                <span>{{ $orgao->sigla }}{{ $orgao->municipio ? ' · '.$orgao->municipio : '' }} – {{ $orgao->uf }}</span>
                @if ($resumo['contrato'])<span>· contrato até {{ $data($resumo['contrato']['fim']) }}</span>@endif
            </div>
        </div>
    </div>
    <dl class="ficha-numeros">
        <div><dt>Armazenamento</dt>
            <dd>{{ $oc['percentual'] !== null ? number_format($oc['percentual'], 1, ',', '.').'%' : $gb($oc['usado_bytes']) }} <small>{{ $oc['contratado_bytes'] ? 'de '.$gb($oc['contratado_bytes']) : '' }}</small></dd>
            @if ($oc['percentual'] !== null)<span class="barra larga {{ $nivel($oc['percentual']) }}" aria-hidden="true"><i class="{{ $pct($oc['percentual']) }}"></i></span>@endif</div>
        <div><dt>Páginas no mês</dt>
            <dd>{{ $num($resumo['paginas_mes']) }} <small>{{ $resumo['franquia_paginas_mes'] ? 'de '.$num($resumo['franquia_paginas_mes']) : '' }}</small></dd>
            @if ($resumo['franquia_paginas_mes'])<span class="barra larga" aria-hidden="true"><i class="{{ $pct($pctPag) }}"></i></span>@endif</div>
        <div><dt>Implantação</dt>
            <dd>{{ $impl['feitas'] }} de {{ $impl['total'] }} <small>etapas</small></dd>
            <span class="barra larga" aria-hidden="true"><i class="{{ $pct($pctImpl) }}"></i></span></div>
        <div><dt>Integridade</dt>
            <dd>@if ($resumo['integridade']){{ $resumo['integridade']['falhas'] ? $resumo['integridade']['falhas'].' com falha' : 'Íntegra' }} <small>em {{ $data($resumo['integridade']['em']) }}</small>@else<small>Ainda não verificada</small>@endif</dd></div>
    </dl>
</section>

<nav class="abas" aria-label="Seções do cliente">
    @foreach ($abas as $k => $rotulo)
        <a href="{{ route('plataforma.cliente', [$orgao, 'aba' => $k]) }}" @if ($aba === $k) aria-current="page" @endif>{{ $rotulo }}</a>
    @endforeach
</nav>

@if ($aba === 'cadastro')
    <form method="post" action="{{ route('plataforma.cliente.cadastro', $orgao) }}" class="cartao">
        @csrf
        <div class="cartao-cab"><div><h2>Cadastro</h2><p>Identificação do órgão e levantamento do acervo.</p></div></div>
        <div class="cartao-corpo">
            @include('plataforma._cadastro', ['orgao' => $orgao])
            <div class="grade2"><div class="campo"><label for="situacao">Situação</label>
                <select id="situacao" name="situacao">@foreach (\App\Models\Orgao::SITUACOES as $k => $r)<option value="{{ $k }}" @selected(old('situacao', $orgao->situacao) === $k)>{{ $r }}</option>@endforeach</select></div></div>
            <div class="rodape-form"><button type="submit" class="btn btn-primario">Salvar cadastro</button></div>
        </div>
    </form>

    <section class="cartao" aria-labelledby="t-contatos">
        <div class="cartao-cab"><div><h2 id="t-contatos">Contatos</h2><p>Quem responde pelo contrato, pelos dados (LGPD) e pela CPAD.</p></div></div>
        <div class="tabela-rolavel"><table class="tabela">
            <caption class="sr">Contatos do cliente por papel</caption>
            <thead><tr><th scope="col">Papel</th><th scope="col">Nome</th><th scope="col">E-mail</th><th scope="col">Telefone</th><th scope="col"><span class="sr">Ação</span></th></tr></thead>
            <tbody>
            @foreach (\App\Models\ContatoCliente::PAPEIS as $papel => $rotulo)
                @php($c = $orgao->contatos->firstWhere('papel', $papel))
                <tr>
                    <th scope="row">{{ $rotulo }}</th>
                    <td><input form="ct-{{ $papel }}" name="nome" value="{{ $c?->nome }}" maxlength="120" required aria-label="Nome do {{ mb_strtolower($rotulo) }}"></td>
                    <td><input form="ct-{{ $papel }}" name="email" type="email" value="{{ $c?->email }}" maxlength="190" aria-label="E-mail do {{ mb_strtolower($rotulo) }}"></td>
                    <td><input form="ct-{{ $papel }}" name="telefone" value="{{ $c?->telefone }}" maxlength="30" aria-label="Telefone do {{ mb_strtolower($rotulo) }}"></td>
                    <td><form id="ct-{{ $papel }}" method="post" action="{{ route('plataforma.cliente.contato', $orgao) }}">@csrf<input type="hidden" name="papel" value="{{ $papel }}"><button type="submit" class="btn btn-secundario btn-sm">Salvar<span class="sr"> {{ mb_strtolower($rotulo) }}</span></button></form></td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
    </section>
@endif

@if ($aba === 'contrato')
    <section class="cartao" aria-labelledby="t-vigente">
        <div class="cartao-cab"><div><h2 id="t-vigente">Contrato vigente</h2><p>Lei 14.133: vigência, cobrança, franquias e atendimento.</p></div></div>
        <div class="cartao-corpo">
            @if ($contrato)
                <dl class="dl">
                    <dt>Número</dt><dd class="mono">{{ $contrato->numero }}</dd>
                    <dt>Plano</dt><dd><span class="plano {{ $contrato->plano->codigo }}">{{ $contrato->plano->nome }}</span></dd>
                    <dt>Processo licitatório</dt><dd>{{ $contrato->processo_licitatorio ?? '—' }} {{ $contrato->modalidade ? '('.$contrato->modalidade.')' : '' }}</dd>
                    <dt>Vigência</dt><dd>{{ $data($contrato->inicio) }} a {{ $data($contrato->fimVigente()) }} <span class="selo {{ $contrato->diasParaVencer() <= 30 ? 'critico' : ($contrato->diasParaVencer() <= 90 ? 'atencao' : 'ok') }}">{{ $contrato->diasParaVencer() }} dia(s) para vencer</span></dd>
                    <dt>Cobrança</dt><dd>{{ \App\Models\Contrato::FORMAS_COBRANCA[$contrato->forma_cobranca] }}
                        @if ($contrato->valor_mensal) · R$ {{ number_format($contrato->valor_mensal, 2, ',', '.') }} por mês @endif
                        @if ($contrato->valor_pagina) · R$ {{ number_format($contrato->valor_pagina, 4, ',', '.') }} por página @endif</dd>
                    <dt>Franquias</dt><dd>{{ $num($contrato->franquia('franquia_paginas_mes')) }} páginas por mês · {{ $num($contrato->franquia('armazenamento_gb')) }} GB · {{ $contrato->franquia('usuarios') }} usuários · {{ $contrato->franquia('estacoes') }} estações</dd>
                    <dt>SLA</dt><dd>{{ number_format($contrato->plano->sla_disponibilidade, 2, ',', '.') }}% de disponibilidade · atendimento em até {{ $contrato->plano->sla_atendimento_horas }} h</dd>
                    @if ($contrato->aditivos->isNotEmpty())
                        <dt>Aditivos</dt><dd><ul>@foreach ($contrato->aditivos as $ad)<li>{{ $ad->numero }} ({{ $data($ad->assinado_em) }}): {{ $ad->objeto }}{{ $ad->nova_data_fim ? ' · prorrogado até '.$data($ad->nova_data_fim) : '' }}</li>@endforeach</ul></dd>
                    @endif
                </dl>
            @else
                <p>Sem contrato vigente. Enquanto não houver, o cliente fica só com o acervo básico.</p>
            @endif
        </div>
    </section>

    <form method="post" action="{{ route('plataforma.cliente.contrato', $orgao) }}" class="cartao">
        @csrf
        <div class="cartao-cab"><div><h2>{{ $contrato ? 'Editar contrato vigente' : 'Cadastrar contrato' }}</h2><p>Cadastrar um contrato novo encerra o anterior, que continua no histórico.</p></div></div>
        <div class="cartao-corpo">
            @if ($contrato)<input type="hidden" name="contrato_id" value="{{ $contrato->id }}">@endif
            @php($cv = fn ($campo) => old($campo, $contrato?->{$campo} instanceof \DateTimeInterface ? $contrato->{$campo}->toDateString() : $contrato?->{$campo}))
            <div class="grade2">
                <div class="campo"><label for="plano_id">Plano</label><select id="plano_id" name="plano_id">@foreach ($planos as $p)<option value="{{ $p->id }}" @selected((int) $cv('plano_id') === $p->id)>{{ $p->nome }}</option>@endforeach</select></div>
                <div class="campo"><label for="numero">Número do contrato <span class="obrigatorio" aria-hidden="true">*</span></label><input id="numero" name="numero" value="{{ $cv('numero') }}" required maxlength="40"></div>
                <div class="campo"><label for="processo_licitatorio">Processo licitatório</label><input id="processo_licitatorio" name="processo_licitatorio" value="{{ $cv('processo_licitatorio') }}" maxlength="60"></div>
                <div class="campo"><label for="modalidade">Modalidade</label><input id="modalidade" name="modalidade" value="{{ $cv('modalidade') }}" maxlength="60" placeholder="Pregão eletrônico"></div>
                <div class="campo"><label for="inicio">Início <span class="obrigatorio" aria-hidden="true">*</span></label><input id="inicio" name="inicio" type="date" value="{{ $cv('inicio') }}" required></div>
                <div class="campo"><label for="fim">Fim <span class="obrigatorio" aria-hidden="true">*</span></label><input id="fim" name="fim" type="date" value="{{ $cv('fim') }}" required></div>
                <div class="campo"><label for="forma_cobranca">Forma de cobrança</label><select id="forma_cobranca" name="forma_cobranca">@foreach (\App\Models\Contrato::FORMAS_COBRANCA as $k => $r)<option value="{{ $k }}" @selected($cv('forma_cobranca') === $k)>{{ $r }}</option>@endforeach</select></div>
                <div class="campo"><label for="valor_mensal">Valor mensal (R$)</label><input id="valor_mensal" name="valor_mensal" type="number" step="0.01" min="0" value="{{ $cv('valor_mensal') }}"></div>
                <div class="campo"><label for="valor_pagina">Valor por página (R$)</label><input id="valor_pagina" name="valor_pagina" type="number" step="0.0001" min="0" value="{{ $cv('valor_pagina') }}"></div>
            </div>
            <fieldset><legend>Franquias deste contrato (em branco = as do plano)</legend>
                <div class="grade2">
                    <div class="campo"><label for="franquia_paginas_mes">Páginas por mês</label><input id="franquia_paginas_mes" name="franquia_paginas_mes" type="number" min="0" value="{{ $cv('franquia_paginas_mes') }}"></div>
                    <div class="campo"><label for="armazenamento_gb">Armazenamento (GB)</label><input id="armazenamento_gb" name="armazenamento_gb" type="number" min="1" value="{{ $cv('armazenamento_gb') }}"></div>
                    <div class="campo"><label for="usuarios">Usuários</label><input id="usuarios" name="usuarios" type="number" min="1" value="{{ $cv('usuarios') }}"></div>
                    <div class="campo"><label for="estacoes">Estações</label><input id="estacoes" name="estacoes" type="number" min="0" value="{{ $cv('estacoes') }}"></div>
                </div>
            </fieldset>
            <div class="campo"><label for="observacoes">Observações</label><textarea id="observacoes" name="observacoes" rows="3" maxlength="2000">{{ $cv('observacoes') }}</textarea></div>
            <div class="rodape-form"><button type="submit" class="btn btn-primario">{{ $contrato ? 'Salvar contrato' : 'Cadastrar contrato' }}</button></div>
        </div>
    </form>

    @if ($contrato)
        <form method="post" action="{{ route('plataforma.cliente.aditivo', $orgao) }}" class="cartao">
            @csrf
            <div class="cartao-cab"><div><h2>Registrar aditivo</h2><p>Prorrogação de prazo, acréscimo de franquia ou outra alteração.</p></div></div>
            <div class="cartao-corpo">
                <div class="grade2">
                    <div class="campo"><label for="ad-numero">Número <span class="obrigatorio" aria-hidden="true">*</span></label><input id="ad-numero" name="numero" required maxlength="40"></div>
                    <div class="campo"><label for="ad-assinado">Assinado em <span class="obrigatorio" aria-hidden="true">*</span></label><input id="ad-assinado" name="assinado_em" type="date" required></div>
                    <div class="campo"><label for="ad-fim">Nova data de fim (prorrogação)</label><input id="ad-fim" name="nova_data_fim" type="date"></div>
                </div>
                <div class="campo"><label for="ad-objeto">Objeto <span class="obrigatorio" aria-hidden="true">*</span></label><input id="ad-objeto" name="objeto" required maxlength="255"></div>
                <div class="rodape-form"><button type="submit" class="btn btn-secundario">Registrar aditivo</button></div>
            </div>
        </form>
    @endif

    <section class="cartao" aria-labelledby="t-planos">
        <div class="cartao-cab"><div><h2 id="t-planos">Planos</h2><p>Franquias e módulos de cada plano.</p></div></div>
        <div class="tabela-rolavel"><table class="tabela">
            <caption class="sr">Comparação dos planos</caption>
            <thead><tr><th scope="col">Plano</th><th scope="col" class="num">Páginas por mês</th><th scope="col" class="num">Armazenamento</th><th scope="col" class="num">Usuários</th><th scope="col" class="num">Estações</th><th scope="col">Módulos</th></tr></thead>
            <tbody>@foreach ($planos as $p)
                <tr><th scope="row"><span class="plano {{ $p->codigo }}">{{ $p->nome }}</span></th><td class="num">{{ $num($p->franquia_paginas_mes) }}</td><td class="num">{{ $num($p->armazenamento_gb) }} GB</td><td class="num">{{ $p->usuarios }}</td><td class="num">{{ $p->estacoes }}</td>
                    <td>{{ collect($p->modulos)->map(fn ($m) => $catalogo[$m] ?? $m)->implode('; ') ?: 'Só o acervo' }}</td></tr>
            @endforeach</tbody>
        </table></div>
    </section>
@endif

@if ($aba === 'modulos')
    <form method="post" action="{{ route('plataforma.cliente.modulos', $orgao) }}" class="cartao">
        @csrf
        <div class="cartao-cab"><div><h2>Módulos</h2><p>Cada módulo segue o plano, a não ser que você ligue ou desligue só para este cliente. Módulo desligado some do menu e é bloqueado no servidor.</p></div></div>
        <div class="tabela-rolavel"><table class="tabela">
            <caption class="sr">Módulos do cliente</caption>
            <thead><tr><th scope="col">Módulo</th><th scope="col">No plano</th><th scope="col">Para este cliente</th><th scope="col">Situação</th></tr></thead>
            <tbody>
            @php($doPlano = $contrato?->plano?->modulos ?? [])
            @php($excecoes = (array) ($orgao->modulos ?? []))
            @foreach ($catalogo as $m => $rotulo)
                @php($atual = array_key_exists($m, $excecoes) ? ($excecoes[$m] ? 'ligado' : 'desligado') : 'plano')
                <tr>
                    <th scope="row"><label for="mod-{{ $m }}">{{ $rotulo }}</label></th>
                    <td>{{ in_array($m, $doPlano, true) ? 'Incluído' : 'Não incluído' }}</td>
                    <td><select id="mod-{{ $m }}" name="modulo[{{ $m }}]">
                        <option value="plano" @selected($atual === 'plano')>Seguir o plano</option>
                        <option value="ligado" @selected($atual === 'ligado')>Ligar</option>
                        <option value="desligado" @selected($atual === 'desligado')>Desligar</option>
                    </select></td>
                    <td>{!! $efetivos[$m] ? '<span class="selo ok">Ligado</span>' : '<span class="selo">Desligado</span>' !!}</td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        <div class="cartao-corpo"><div class="rodape-form"><button type="submit" class="btn btn-primario">Salvar módulos</button></div></div>
    </form>
@endif

@if ($aba === 'implantacao')
    <section class="cartao" aria-labelledby="t-etapas">
        <div class="cartao-cab"><div><h2 id="t-etapas">Etapas da implantação</h2><p>{{ $impl['feitas'] }} de {{ $impl['total'] }} etapas concluídas. Com todas realizadas, o cliente passa sozinho para “ativo”.</p></div></div>
        <div class="cartao-corpo">
            <ol class="etapas-tempo" aria-hidden="true">@foreach ($orgao->etapas as $e)<li class="{{ $e->realizado_em ? 'feita' : ($e->atrasada() ? 'atrasada' : '') }}"></li>@endforeach</ol>
        </div>
        <div class="tabela-rolavel"><table class="tabela">
            <caption class="sr">Etapas da implantação</caption>
            <thead><tr><th scope="col">Etapa</th><th scope="col">Prevista</th><th scope="col">Realizada</th><th scope="col">Responsável</th><th scope="col">Observação</th><th scope="col"><span class="sr">Ação</span></th></tr></thead>
            <tbody>
            @foreach ($orgao->etapas as $e)
                <tr>
                    <th scope="row">{{ $e->ordem }}. {{ $e->nome }} @if ($e->realizado_em)<span class="selo ok">Concluída</span>@elseif ($e->atrasada())<span class="selo atencao">Atrasada</span>@endif</th>
                    <td><input form="et-{{ $e->id }}" type="date" name="previsto_em" value="{{ $e->previsto_em?->toDateString() }}" aria-label="Previsão de {{ $e->nome }}"></td>
                    <td><input form="et-{{ $e->id }}" type="date" name="realizado_em" value="{{ $e->realizado_em?->toDateString() }}" aria-label="Realização de {{ $e->nome }}"></td>
                    <td><input form="et-{{ $e->id }}" name="responsavel" value="{{ $e->responsavel }}" maxlength="120" aria-label="Responsável por {{ $e->nome }}"></td>
                    <td><input form="et-{{ $e->id }}" name="observacao" value="{{ $e->observacao }}" maxlength="255" aria-label="Observação de {{ $e->nome }}"></td>
                    <td><form id="et-{{ $e->id }}" method="post" action="{{ route('plataforma.cliente.etapa', [$orgao, $e]) }}">@csrf<button type="submit" class="btn btn-secundario btn-sm">Salvar<span class="sr"> {{ $e->nome }}</span></button></form></td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
    </section>

    <section class="cartao" aria-labelledby="t-docs">
        <div class="cartao-cab"><div><h2 id="t-docs">Documentos da implantação</h2><p>Portaria da CPAD, termo de referência, tabela de temporalidade e ata de aceite.</p></div></div>
        <div class="cartao-corpo">
            @if ($orgao->documentosImplantacao->isEmpty())
                <p class="ajuda">Nenhum documento registrado.</p>
            @else
                <ul>@foreach ($orgao->documentosImplantacao as $d)<li><b>{{ \App\Models\DocumentoImplantacao::TIPOS[$d->tipo] ?? $d->tipo }}</b>{{ $d->numero ? ' nº '.$d->numero : '' }} ({{ $data($d->data) }}): {{ $d->descricao }}</li>@endforeach</ul>
            @endif
            <form method="post" action="{{ route('plataforma.cliente.documento', $orgao) }}">
                @csrf
                <div class="grade2">
                    <div class="campo"><label for="doc-tipo">Tipo</label><select id="doc-tipo" name="tipo">@foreach (\App\Models\DocumentoImplantacao::TIPOS as $k => $r)<option value="{{ $k }}">{{ $r }}</option>@endforeach</select></div>
                    <div class="campo"><label for="doc-numero">Número</label><input id="doc-numero" name="numero" maxlength="60"></div>
                    <div class="campo"><label for="doc-data">Data</label><input id="doc-data" name="data" type="date"></div>
                </div>
                <div class="campo"><label for="doc-descricao">Descrição <span class="obrigatorio" aria-hidden="true">*</span></label><input id="doc-descricao" name="descricao" required maxlength="255"></div>
                <div class="rodape-form"><button type="submit" class="btn btn-secundario">Registrar documento</button></div>
            </form>
        </div>
    </section>
@endif

@if ($aba === 'preservacao')
    <section class="cartao" aria-labelledby="t-ocupacao">
        <div class="cartao-cab"><div><h2 id="t-ocupacao">Espaço de armazenamento</h2><p>Medido pelo sistema todo dia, somando os arquivos guardados do cliente.</p></div>
            <div class="acoes"><form method="post" action="{{ route('plataforma.cliente.medir', $orgao) }}">@csrf<button type="submit" class="btn btn-secundario btn-sm">Medir agora</button></form></div></div>
        <div class="cartao-corpo">
            @if ($oc['percentual'] !== null)<p><span class="barra larga {{ $nivel($oc['percentual']) }}" aria-hidden="true"><i class="{{ $pct($oc['percentual']) }}"></i></span></p>@endif
            <dl class="dl">
                <dt>Contratado</dt><dd>{{ $gb($oc['contratado_bytes']) }}</dd>
                <dt>Usado</dt><dd>{{ $gb($oc['usado_bytes']) }}{{ $oc['percentual'] !== null ? ' ('.number_format($oc['percentual'], 1, ',', '.').'%)' : '' }}</dd>
                <dt>Crescimento por mês</dt><dd>{{ $oc['crescimento_mes_bytes'] === null ? 'Ainda sem histórico (são precisas duas medições)' : $gb($oc['crescimento_mes_bytes']) }}</dd>
                <dt>No ritmo atual, o espaço acaba em</dt><dd>{{ $oc['esgota_em'] ? $data($oc['esgota_em']) : '—' }}</dd>
                <dt>Última medição</dt><dd>{{ $oc['medido_em'] ? \Illuminate\Support\Carbon::parse($oc['medido_em'])->format('d/m/Y H:i') : 'Nunca' }}</dd>
            </dl>
        </div>
    </section>

    <section class="cartao" aria-labelledby="t-locais">
        <div class="cartao-cab"><div><h2 id="t-locais">Locais de armazenamento</h2><p>Principal, réplica e cópia fria. Sem credenciais aqui: chaves de acesso ficam só no .env do servidor.</p></div></div>
        <div class="cartao-corpo locais">
            @foreach (\App\Models\LocalArmazenamento::PAPEIS as $papel => $rotulo)
                @php($l = $orgao->locais->firstWhere('papel', $papel))
                <form method="post" action="{{ route('plataforma.cliente.local', $orgao) }}">
                    @csrf
                    <input type="hidden" name="papel" value="{{ $papel }}">
                    <fieldset class="local"><legend><span>{{ $rotulo }}</span>@if ($l)<span class="selo {{ $l->situacao === 'ok' ? 'ok' : ($l->situacao === 'indisponivel' ? 'critico' : 'atencao') }}">{{ \App\Models\LocalArmazenamento::SITUACOES[$l->situacao] }}</span>@else<span class="selo">Não cadastrado</span>@endif</legend>
                        <div class="campo"><label for="lp-{{ $papel }}">Provedor</label><input id="lp-{{ $papel }}" name="provedor" value="{{ $l?->provedor }}" required maxlength="80"></div>
                        <div class="campo"><label for="lr-{{ $papel }}">Região</label><input id="lr-{{ $papel }}" name="regiao" value="{{ $l?->regiao }}" required maxlength="60" placeholder="São Paulo (sa-east-1)"></div>
                        <div class="campo"><label for="le-{{ $papel }}">Bucket ou caminho</label><input id="le-{{ $papel }}" name="endereco" value="{{ $l?->endereco }}" maxlength="190"></div>
                        <div class="grade2">
                            <div class="campo"><label for="lc-{{ $papel }}">Capacidade (GB)</label><input id="lc-{{ $papel }}" name="capacidade_gb" type="number" min="1" value="{{ $l?->capacidade_gb }}"></div>
                            <div class="campo"><label for="ls-{{ $papel }}">Situação</label><select id="ls-{{ $papel }}" name="situacao">@foreach (\App\Models\LocalArmazenamento::SITUACOES as $k => $r)<option value="{{ $k }}" @selected(($l?->situacao ?? 'ok') === $k)>{{ $r }}</option>@endforeach</select></div>
                            <div class="campo"><label for="lb-{{ $papel }}">Último backup</label><input id="lb-{{ $papel }}" name="ultimo_backup_em" type="date" value="{{ $l?->ultimo_backup_em?->toDateString() }}"></div>
                            <div class="campo"><label for="lt-{{ $papel }}">Último teste de restauração</label><input id="lt-{{ $papel }}" name="ultimo_teste_restauracao_em" type="date" value="{{ $l?->ultimo_teste_restauracao_em?->toDateString() }}"></div>
                        </div>
                        <label class="marcar"><input type="checkbox" name="bloqueio_exclusao" value="1" @checked($l?->bloqueio_exclusao)> Bloqueio contra exclusão pelo prazo da tabela</label>
                        <button type="submit" class="btn btn-secundario btn-sm">Salvar {{ mb_strtolower($rotulo) }}</button>
                    </fieldset>
                </form>
            @endforeach
        </div>
    </section>

    <section class="cartao" aria-labelledby="t-integridade">
        <div class="cartao-cab"><div><h2 id="t-integridade">Verificação de integridade</h2><p>O SHA-256 de cada PDF/A certificado é recalculado e comparado com o da certificação, toda semana.</p></div>
            <div class="acoes"><form method="post" action="{{ route('plataforma.cliente.integridade', $orgao) }}">@csrf<button type="submit" class="btn btn-secundario btn-sm">Verificar agora</button></form></div></div>
        <div class="tabela-rolavel"><table class="tabela">
            <caption class="sr">Últimas verificações de integridade</caption>
            <thead><tr><th scope="col">Quando</th><th scope="col" class="num">Conferidos</th><th scope="col" class="num">Hash diferente</th><th scope="col" class="num">Arquivo ausente</th></tr></thead>
            <tbody>@forelse ($verificacoes as $v)
                <tr><td>{{ $v->iniciada_em->format('d/m/Y H:i') }}</td><td class="num">{{ $num($v->conferidos) }}</td><td class="num">{!! $v->falhas ? '<span class="selo critico">'.e($v->falhas).'</span>' : '0' !!}</td><td class="num">{{ $num($v->ausentes) }}</td></tr>
            @empty<tr><td colspan="4" class="vazio">Nenhuma verificação ainda.</td></tr>@endforelse</tbody>
        </table></div>
    </section>

    <section class="cartao" aria-labelledby="t-medicoes">
        <div class="cartao-cab"><div><h2 id="t-medicoes">Histórico de medições</h2></div></div>
        <div class="tabela-rolavel"><table class="tabela">
            <caption class="sr">Medições do espaço usado</caption>
            <thead><tr><th scope="col">Quando</th><th scope="col" class="num">Arquivos</th><th scope="col" class="num">Espaço usado</th></tr></thead>
            <tbody>@forelse ($medicoes as $m)<tr><td>{{ $m->medido_em->format('d/m/Y H:i') }}</td><td class="num">{{ $num($m->arquivos) }}</td><td class="num">{{ $gb($m->bytes) }}</td></tr>
            @empty<tr><td colspan="3" class="vazio">Nenhuma medição ainda.</td></tr>@endforelse</tbody>
        </table></div>
    </section>
@endif

@if ($aba === 'uso')
    <ul class="kpis" aria-label="Uso no mês">
        <li class="kpi"><span class="ico">@include('plataforma._icone', ['i' => 'paginas'])</span><div><b>{{ $num($resumo['paginas_mes']) }}</b><span>páginas certificadas no mês{{ $resumo['franquia_paginas_mes'] ? ' de '.$num($resumo['franquia_paginas_mes']) : '' }}</span></div></li>
        <li class="kpi"><span class="ico">@include('plataforma._icone', ['i' => 'usuarios'])</span><div><b>{{ $resumo['usuarios'] }}</b><span>usuários ativos{{ $resumo['franquia_usuarios'] ? ' de '.$resumo['franquia_usuarios'] : '' }}</span></div></li>
        <li class="kpi"><span class="ico">@include('plataforma._icone', ['i' => 'armazenamento'])</span><div><b>{{ $resumo['estacoes'] }}</b><span>estações ativas{{ $resumo['franquia_estacoes'] !== null ? ' de '.$resumo['franquia_estacoes'] : '' }}</span></div></li>
        <li class="kpi {{ $resumo['integridade'] && $resumo['integridade']['falhas'] ? 'critico' : 'ok' }}"><span class="ico">@include('plataforma._icone', ['i' => 'escudo'])</span><div><b>{{ $resumo['integridade'] ? $data($resumo['integridade']['em']) : '—' }}</b><span>última verificação de integridade</span></div></li>
    </ul>
    <section class="cartao" aria-labelledby="t-alertas-cliente">
        <div class="cartao-cab"><div><h2 id="t-alertas-cliente">Alertas</h2><p>Franquia ultrapassada gera alerta, mas não bloqueia: o órgão público não pode parar.</p></div></div>
        @if (empty($resumo['alertas']))
            <p class="vazio">Nenhum alerta.</p>
        @else
            <ul class="alertas">@foreach ($resumo['alertas'] as $x)<li><span class="selo {{ $x['nivel'] }}">{{ $x['nivel'] === 'critico' ? 'Crítico' : 'Atenção' }}</span> <span>{{ $x['texto'] }}</span></li>@endforeach</ul>
        @endif
    </section>
@endif

@if ($aba === 'encerramento')
    <section class="cartao" aria-labelledby="t-encerramento">
        <div class="cartao-cab"><div><h2 id="t-encerramento">Encerramento e devolução do acervo</h2><p>Contrato de operador de dados (LGPD): devolução comprovada e prazo para eliminar os dados.</p></div></div>
        <div class="cartao-corpo">
            <ol>
                <li>O gestor do cliente gera o <b>pacote de devolução</b> em Gestão › Exportação e devolução (BagIt com o PDF/A e os metadados, mais o relatório assinado).</li>
                <li>Depois da entrega, registre aqui a data da devolução. O cliente passa a “em encerramento”, e o prazo para eliminar os dados no Acervium fica em {{ \App\Servicos\Plataforma\Clientes::DIAS_ATE_ELIMINAR }} dias.</li>
            </ol>
            <dl class="dl">
                <dt>Situação</dt><dd>{{ $resumo['situacao_rotulo'] }}</dd>
                <dt>Devolvido em</dt><dd>{{ $data($orgao->devolvido_em) }}</dd>
                <dt>Eliminar os dados até</dt><dd>{{ $data($orgao->eliminar_dados_ate) }}</dd>
            </dl>
            <h3>Pacotes gerados</h3>
            @if ($pacotes->isEmpty())
                <p class="ajuda">Nenhum pacote gerado.</p>
            @else
                <ul>@foreach ($pacotes as $p)<li>{{ $p->created_at->format('d/m/Y H:i') }} · {{ $p->finalidade === 'devolucao' ? 'Devolução' : 'Exportação' }} · {{ $p->dossies }} dossiês, {{ $p->volumes }} volumes · manifesto <span class="mono">{{ substr($p->hash_manifesto, 0, 16) }}…</span></li>@endforeach</ul>
            @endif
            <form method="post" action="{{ route('plataforma.cliente.devolucao', $orgao) }}">
                @csrf
                <div class="grade2"><div class="campo"><label for="devolvido_em">Data da devolução</label><input id="devolvido_em" name="devolvido_em" type="date" max="{{ now()->toDateString() }}" required></div></div>
                <div class="rodape-form"><button type="submit" class="btn btn-primario">Registrar devolução</button></div>
            </form>
        </div>
    </section>
@endif
@endsection
