@extends('layouts.app')

@section('titulo', 'Enviar documentos')

@php($rotuloStatus = ['capturado' => 'Aguardando OCR', 'em_conferencia' => 'Em conferência', 'certificado' => 'Certificado', 'bloqueado' => 'Bloqueado', 'sem_certificacao' => 'Sem certificação'])
@php($seloStatus = ['capturado' => 'atencao', 'em_conferencia' => '', 'certificado' => 'ok', 'bloqueado' => 'critico', 'sem_certificacao' => 'marca'])
@php($generos = \App\Servicos\Captura\CapturaWeb::GENEROS)

@section('conteudo')
<section class="usuarios" aria-labelledby="t-captura">
    <h1 id="t-captura">Enviar documentos</h1>
    <p class="ajuda">Escaneie o documento em PDF e envie aqui. O sistema guarda o arquivo, faz o OCR (texto pesquisável) e gera o PDF/A; depois de conferido, o volume é certificado.</p>

    @if (session('status'))<p class="aviso ok" role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())
        <div class="aviso" role="alert"><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    @if ($fundos->isEmpty() || $classes->isEmpty())
        <p class="aviso" role="alert">Antes de enviar, cadastre pelo menos um fundo e uma classe em
            @if (\App\Support\Menu::permite(auth()->user(), 'estrutura'))<a href="{{ route('estrutura') }}">Estrutura do acervo</a>@else Estrutura do acervo (peça à gestão do arquivo)@endif.</p>
    @else
    <section class="cartao" aria-labelledby="t-novo">
        <div class="cartao-cab"><div><h2 id="t-novo">Novo documento</h2><p>Um PDF por volume. Arquivos de até {{ $maxMb }} MB; processo maior, escaneie em volumes.</p></div></div>
        <form class="cartao-corpo" method="post" action="{{ route('captura.dossie') }}" enctype="multipart/form-data">
            @csrf
            <div class="grade2">
                <div class="campo"><label for="fundo_id">Fundo</label><select id="fundo_id" name="fundo_id" required>@foreach ($fundos as $f)<option value="{{ $f->id }}" @selected((int) old('fundo_id') === $f->id)>{{ $f->sigla }} - {{ $f->nome_curto }}</option>@endforeach</select></div>
                <div class="campo"><label for="classe_id">Classe</label><select id="classe_id" name="classe_id" required>@foreach ($classes as $c)<option value="{{ $c->id }}" @selected((int) old('classe_id') === $c->id)>{{ $c->codigo }} {{ $c->nome }}</option>@endforeach</select></div>
                <div class="campo"><label for="natureza">Natureza</label><select id="natureza" name="natureza"><option value="processo" @selected(old('natureza') === 'processo')>Processo</option><option value="documento_avulso" @selected(old('natureza') === 'documento_avulso')>Documento avulso</option></select></div>
                <div class="campo"><label for="numero">Número (do processo ou documento)</label><input id="numero" name="numero" value="{{ old('numero') }}" maxlength="30" placeholder="0123/2014"></div>
                <div class="campo"><label for="ano">Ano</label><input id="ano" name="ano" type="number" min="1800" max="{{ date('Y') }}" value="{{ old('ano') }}" required></div>
                <div class="campo"><label for="interessado">Interessado</label><input id="interessado" name="interessado" value="{{ old('interessado') }}" maxlength="180"></div>
            </div>
            <div class="campo"><label for="assunto">Assunto</label><input id="assunto" name="assunto" value="{{ old('assunto') }}" required maxlength="255"></div>
            <div class="grade2">
                <div class="campo"><label for="tipo_documental">Tipo documental</label><input id="tipo_documental" name="tipo_documental" value="{{ old('tipo_documental') }}" required maxlength="120" placeholder="Ofício, ata, contrato..."></div>
                <div class="campo"><label for="data_producao">Data de produção do original</label><input id="data_producao" name="data_producao" value="{{ old('data_producao') }}" required maxlength="30" placeholder="12/03/2014 ou 2014"></div>
                <div class="campo"><label for="sigilo">Acesso</label><select id="sigilo" name="sigilo"><option value="publico" @selected(old('sigilo') === 'publico')>Público</option><option value="restrito" @selected(old('sigilo', 'restrito') === 'restrito')>Restrito</option><option value="sigiloso" @selected(old('sigilo') === 'sigiloso')>Sigiloso</option></select></div>
                <div class="campo"><label for="genero">Gênero</label><select id="genero" name="genero">@foreach ($generos as $g)<option @selected(old('genero', 'Textual') === $g)>{{ $g }}</option>@endforeach</select></div>
                <div class="campo"><label for="autor">Autor (quem produziu o original)</label><input id="autor" name="autor" value="{{ old('autor', $autorPadrao) }}" maxlength="180"></div>
                <div class="campo"><label for="local">Local da digitalização</label><input id="local" name="local" value="{{ old('local', $localPadrao) }}" maxlength="180"></div>
                <div class="campo"><label for="folhas">Folhas do original</label><input id="folhas" name="folhas" type="number" min="1" max="5000" value="{{ old('folhas') }}" required></div>
                <div class="campo"><label for="pdf">PDF escaneado</label><input id="pdf" name="pdf" type="file" accept="application/pdf,.pdf" required></div>
            </div>
            <div class="campo">
                <label class="marcar"><input type="checkbox" name="contem_dado_pessoal" value="1" @checked(old('contem_dado_pessoal'))> Contém dado pessoal</label>
                <label class="marcar"><input type="checkbox" name="contem_dado_saude" value="1" @checked(old('contem_dado_saude'))> Contém dado de saúde</label>
            </div>
            <p><button type="submit" class="btn btn-primario">Enviar documento</button></p>
        </form>
    </section>

    <section class="cartao" aria-labelledby="t-volume">
        <div class="cartao-cab"><div><h2 id="t-volume">Novo volume em dossiê existente</h2><p>Continuação de um processo já enviado. Os metadados repetem os do volume anterior.</p></div></div>
        <form class="cartao-corpo" method="post" action="{{ route('captura.volume') }}" enctype="multipart/form-data">
            @csrf
            <div class="grade2">
                <div class="campo"><label for="dossie">Código do dossiê</label><input id="dossie" name="dossie" value="{{ old('dossie') }}" required maxlength="30" list="lista-dossies" placeholder="PA-0123-2014">
                    <datalist id="lista-dossies">@foreach ($dossies as $d)<option value="{{ $d->codigo }}">{{ \Illuminate\Support\Str::limit($d->assunto, 60) }}</option>@endforeach</datalist></div>
                <div class="campo"><label for="v-folhas">Folhas deste volume</label><input id="v-folhas" name="folhas" type="number" min="1" max="5000" required></div>
                <div class="campo"><label for="v-pdf">PDF escaneado</label><input id="v-pdf" name="pdf" type="file" accept="application/pdf,.pdf" required></div>
            </div>
            <p><button type="submit" class="btn btn-secundario">Enviar volume</button></p>
        </form>
    </section>
    @endif

    <section class="cartao" aria-labelledby="t-fila">
        <div class="cartao-cab"><div><h2 id="t-fila">Documentos enviados</h2><p>O OCR leva alguns minutos por volume. Atualize a página para ver a situação.</p></div>
            <div class="acoes"><a href="{{ route('captura', ['situacao' => 'pendentes']) }}" @if ($situacao === 'pendentes') aria-current="page" @endif>Pendentes</a> · <a href="{{ route('captura', ['situacao' => 'certificados']) }}" @if ($situacao === 'certificados') aria-current="page" @endif>Certificados</a> · <a href="{{ route('captura', ['situacao' => 'todos']) }}" @if ($situacao === 'todos') aria-current="page" @endif>Todos</a></div></div>
        <div class="tabela-rolavel">
            <table class="tabela">
                <thead><tr><th scope="col">Dossiê</th><th scope="col" class="num">Volume</th><th scope="col">Assunto</th><th scope="col" class="num">Folhas (declaradas / lidas)</th><th scope="col">Situação</th><th scope="col">Ação</th></tr></thead>
                <tbody>
                @forelse ($volumes as $v)
                    <tr>
                        <th scope="row">{{ $v->dossie->codigo }}</th>
                        <td class="num">{{ $v->numero_volume }}</td>
                        <td>{{ \Illuminate\Support\Str::limit($v->dossie->assunto, 70) }}</td>
                        <td class="num">{{ $v->folhas_declaradas }} / {{ $v->status === 'capturado' ? '—' : $v->folhas_lidas }}</td>
                        <td><span class="selo {{ $seloStatus[$v->status] ?? '' }}">{{ $rotuloStatus[$v->status] ?? $v->status }}</span></td>
                        <td>
                            @if ($podeCertificar && $v->status === 'em_conferencia')
                                @if ($v->contagemLiberada())
                                    <form method="post" action="{{ route('captura.certificar', $v) }}">@csrf<button type="submit" class="btn btn-primario btn-sm">Certificar<span class="sr"> {{ $v->dossie->codigo }} volume {{ $v->numero_volume }}</span></button></form>
                                @else
                                    <form method="post" action="{{ route('captura.justificar', $v) }}">@csrf
                                        <label for="just-{{ $v->id }}" class="sr">Justificativa da diferença de folhas</label>
                                        <input id="just-{{ $v->id }}" name="justificativa" required minlength="10" maxlength="1000" placeholder="Por que as folhas não batem (ex.: versos em branco)">
                                        <button type="submit" class="btn btn-sm btn-secundario">Justificar</button></form>
                                @endif
                            @elseif ($v->status === 'capturado')
                                <small class="ajuda">Aguardando o OCR</small>
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="vazio">Nenhum documento {{ $situacao === 'certificados' ? 'certificado' : 'enviado' }} ainda.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
</section>
@endsection
