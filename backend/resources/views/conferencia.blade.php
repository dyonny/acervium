@extends('layouts.app')

@section('titulo', 'Conferência')

@php
    $generos = \App\Servicos\Captura\CapturaWeb::GENEROS;
    // Ordem de preferência do valor de cada campo: o que a pessoa já digitou (old), o que o lote herdou, o que o OCR achou, o padrão.
    $herdado = $captura ? array_filter(['fundo_id' => $captura->fundo_id, 'classe_id' => $captura->classe_id, 'ano' => $captura->ano]) : [];
    if ($captura && $fundos->count() === 1 && ! isset($herdado['fundo_id'])) {
        $herdado['fundo_id'] = $fundos->first()->id;
    }
    $valor = fn (string $campo, $padrao = null) => old($campo, $herdado[$campo] ?? $captura?->sugestao($campo) ?? $padrao);
    $selo = function (string $campo, bool $obrigatorio = true) use ($captura, $herdado) {
        if (isset($herdado[$campo])) {
            return '<span class="selo marca">escolhido no envio</span>';
        }
        $s = $captura?->sugestoes[$campo] ?? null;
        if ($s) {
            [$classe, $texto] = $s['nivel'] === 'alto' ? ['ok', 'lido no documento'] : ['atencao', 'sugestão: confira'];

            return '<span class="selo '.$classe.'" title="'.e($s['fonte']).'">'.$texto.'</span>';
        }

        return $obrigatorio ? '<span class="selo critico">não encontrado: preencha</span>' : '<span class="selo">não encontrado</span>';
    };
@endphp

@section('conteudo')
<section class="usuarios conferencia" aria-labelledby="t-conf">
    <h1 id="t-conf">Conferência</h1>
    <p class="ajuda">Confira cada campo olhando o PDF ao lado. Verde foi lido no documento; amarelo é sugestão; vermelho o sistema não achou e você preenche. <b>Enter</b> passa para o próximo campo.</p>

    @if (session('status'))<p class="aviso ok" role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())
        <div class="aviso" role="alert"><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    <div class="conf">
        <nav class="cartao conf-fila" aria-labelledby="t-fila">
            <h2 id="t-fila">Fila ({{ $fila->count() }})</h2>
            @forelse ($fila as $f)
                <a href="{{ route('digitalizacao.conferencia', $f->id) }}" @if ($captura && $captura->id === $f->id) aria-current="true" @endif>
                    <b>{{ ($f->sugestoes['numero']['valor'] ?? null) ? 'Nº '.$f->sugestoes['numero']['valor'] : $f->arquivo }}</b>
                    <small>{{ $f->paginas }} pág. · {{ \Illuminate\Support\Str::limit($f->sugestoes['assunto']['valor'] ?? $f->arquivo, 48) }}</small>
                </a>
            @empty
                <p class="vazio">Nada para conferir. Envie PDFs em <a href="{{ route('digitalizacao') }}">Digitalização</a>.</p>
            @endforelse
        </nav>

        @if ($captura)
        <section class="conf-det" aria-labelledby="t-arquivo">
            <div class="conf-cab">
                <h2 id="t-arquivo">{{ $captura->arquivo }}</h2>
                <p class="ajuda">{{ $captura->paginas }} página(s) lida(s) pelo OCR · enviado {{ $captura->created_at?->diffForHumans(["options" => \Carbon\CarbonInterface::JUST_NOW]) }}</p>
                @if ($captura->sugestao('nato_digital'))
                    <p class="aviso info" role="note">Este PDF nasceu digital (já tinha texto): não é cópia de um papel. Depois de conferir, ele pode ser arquivado sem certificar, na coluna Certificação da Digitalização.</p>
                @endif
            </div>
            <div class="conf-lado">
                <div class="conf-pdf">
                    <iframe src="{{ route('digitalizacao.pdf', $captura) }}" title="PDF escaneado: {{ $captura->arquivo }}"></iframe>
                    <a href="{{ route('digitalizacao.pdf', $captura) }}" target="_blank" rel="noopener">Abrir o PDF em outra aba</a>
                </div>

                <form class="cartao conf-campos" method="post" action="{{ route('digitalizacao.conferir', $captura) }}" id="form-conferir">
                    @csrf
                    <div class="cartao-corpo">
                        <details class="herda" @if (old('dossie')) open @endif>
                            <summary>É continuação (novo volume) de um processo já cadastrado?</summary>
                            <div class="campo"><label for="dossie">Código do dossiê</label><input id="dossie" name="dossie" value="{{ old('dossie') }}" maxlength="30" list="lista-dossies" placeholder="PA-0123-2014">
                                <datalist id="lista-dossies">@foreach ($dossies as $d)<option value="{{ $d->codigo }}">{{ \Illuminate\Support\Str::limit($d->assunto, 60) }}</option>@endforeach</datalist>
                                <p class="ajuda">Preenchido, o PDF entra como volume novo desse dossiê e os campos do processo abaixo são ignorados.</p></div>
                        </details>

                        <div class="grade2">
                            <div class="campo"><label for="numero">Número {!! $selo('numero', false) !!}</label><input id="numero" name="numero" value="{{ $valor('numero') }}" maxlength="30" placeholder="0123/2014"></div>
                            <div class="campo"><label for="ano">Ano {!! $selo('ano') !!}</label><input id="ano" name="ano" type="number" min="1800" max="{{ date('Y') }}" value="{{ $valor('ano') }}"></div>
                        </div>
                        <div class="campo"><label for="assunto">Assunto {!! $selo('assunto') !!}</label><input id="assunto" name="assunto" value="{{ $valor('assunto') }}" maxlength="255"></div>
                        <div class="campo"><label for="interessado">Interessado {!! $selo('interessado', false) !!}</label><input id="interessado" name="interessado" value="{{ $valor('interessado') }}" maxlength="180"></div>
                        <div class="grade2">
                            <div class="campo"><label for="natureza">Natureza {!! $selo('natureza') !!}</label><select id="natureza" name="natureza"><option value="processo" @selected($valor('natureza', 'processo') === 'processo')>Processo</option><option value="documento_avulso" @selected($valor('natureza') === 'documento_avulso')>Documento avulso</option></select></div>
                            <div class="campo"><label for="tipo_documental">Tipo documental {!! $selo('tipo_documental') !!}</label><input id="tipo_documental" name="tipo_documental" value="{{ $valor('tipo_documental') }}" maxlength="120" placeholder="Ofício, ata, contrato..."></div>
                            <div class="campo"><label for="data_producao">Data do original {!! $selo('data_producao') !!}</label><input id="data_producao" name="data_producao" value="{{ $valor('data_producao') }}" maxlength="30" placeholder="12/03/2014 ou 2014"></div>
                            <div class="campo"><label for="folhas">Folhas do papel {!! $selo('folhas') !!}</label><input id="folhas" name="folhas" type="number" min="1" max="5000" value="{{ $valor('folhas') }}" required></div>
                        </div>
                        <div class="grade2">
                            <div class="campo"><label for="fundo_id">Fundo (secretaria) {!! $selo('fundo_id') !!}</label><select id="fundo_id" name="fundo_id"><option value="">Escolha</option>@foreach ($fundos as $f)<option value="{{ $f->id }}" @selected((int) $valor('fundo_id') === $f->id)>{{ $f->sigla }} - {{ $f->nome_curto }}</option>@endforeach</select></div>
                            <div class="campo"><label for="classe_id">Classe {!! $selo('classe_id') !!}</label><select id="classe_id" name="classe_id"><option value="">Escolha</option>@foreach ($classes as $c)<option value="{{ $c->id }}" @selected((int) $valor('classe_id') === $c->id)>{{ $c->codigo }} {{ $c->nome }}</option>@endforeach</select></div>
                            <div class="campo"><label for="sigilo">Acesso</label><select id="sigilo" name="sigilo"><option value="publico" @selected(old('sigilo') === 'publico')>Público</option><option value="restrito" @selected(old('sigilo', 'restrito') === 'restrito')>Restrito</option><option value="sigiloso" @selected(old('sigilo') === 'sigiloso')>Sigiloso</option></select></div>
                            <div class="campo"><label for="genero">Gênero</label><select id="genero" name="genero">@foreach ($generos as $g)<option @selected(old('genero', 'Textual') === $g)>{{ $g }}</option>@endforeach</select></div>
                        </div>
                        <details class="herda">
                            <summary>Autor e local da digitalização</summary>
                            <div class="grade2">
                                <div class="campo"><label for="autor">Autor (quem produziu o original)</label><input id="autor" name="autor" value="{{ old('autor', $autorPadrao) }}" maxlength="180"></div>
                                <div class="campo"><label for="local">Local da digitalização</label><input id="local" name="local" value="{{ old('local', $localPadrao) }}" maxlength="180"></div>
                            </div>
                        </details>
                        <div class="campo">
                            <label class="marcar"><input type="checkbox" name="contem_dado_pessoal" value="1" @checked(old('contem_dado_pessoal', $captura->sugestao('contem_dado_pessoal')))> Contém dado pessoal {!! $captura->sugestao('contem_dado_pessoal') ? $selo('contem_dado_pessoal') : '' !!}</label>
                            <label class="marcar"><input type="checkbox" name="contem_dado_saude" value="1" @checked(old('contem_dado_saude', $captura->sugestao('contem_dado_saude')))> Contém dado de saúde {!! $captura->sugestao('contem_dado_saude') ? $selo('contem_dado_saude') : '' !!}</label>
                        </div>
                        <p><button type="submit" class="btn btn-primario">Confirmar e criar o volume</button></p>
                    </div>
                </form>
            </div>

            <div class="conf-rodape">
                <details class="herda">
                    <summary>Texto lido pelo OCR (primeira página)</summary>
                    <pre class="ocr-texto">{{ \Illuminate\Support\Str::limit($captura->paginasTexto()[0]['texto'] ?? '(sem texto)', 4000) }}</pre>
                </details>
                <form method="post" action="{{ route('digitalizacao.descartar', $captura) }}" data-confirmar="Descartar {{ $captura->arquivo }}? O arquivo será apagado e não entra no acervo.">@csrf
                    <button type="submit" class="btn btn-sm btn-secundario">Descartar este arquivo</button></form>
            </div>
        </section>
        @endif
    </div>
</section>
<script src="@ativo('js/digitalizacao.js')" defer></script>
@endsection
