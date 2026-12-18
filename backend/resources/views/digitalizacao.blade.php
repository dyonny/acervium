@extends('layouts.app')

@section('titulo', 'Digitalização')

@section('conteudo')
<section class="usuarios digitalizacao" id="digitalizacao" aria-labelledby="t-dig" @if ($aguardando->where('status', 'na_fila')->isNotEmpty()) data-aguardando-ocr @endif>
    <div class="leitor-cab dig-cab">
        <h1 id="t-dig">Digitalização</h1>
        <div class="acoes"><button type="button" class="btn btn-secundario btn-sm" id="dig-cheia" aria-pressed="false" hidden>Tela cheia</button></div>
    </div>
    <p class="ajuda dig-ajuda">Escaneie e envie os PDFs, sem preencher nada. O sistema lê o texto (OCR), encontra número, ano, assunto, interessado e datas, e manda para a <a href="{{ route('digitalizacao.conferencia') }}">Conferência</a>, onde você só confere e completa o que ele não achou.</p>

    @if (session('status'))<p class="aviso ok" role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())
        <div class="aviso" role="alert"><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    <section class="cartao" aria-labelledby="t-capturar">
        <div class="cartao-cab"><div><h2 id="t-capturar">Capturar</h2><p>Até {{ $maxArquivos }} PDFs de uma vez, até {{ $maxMb }} MB cada. Um PDF por processo ou documento; processo grande, escaneie em volumes.</p></div>
            <div class="acoes"><a class="btn btn-secundario btn-sm" href="{{ route('captura') }}">Cadastro manual</a></div></div>
        <form class="cartao-corpo" method="post" action="{{ route('digitalizacao.enviar') }}" enctype="multipart/form-data" id="form-captura" data-max-mb="{{ $maxMb }}" data-max-arquivos="{{ $maxArquivos }}">
            @csrf
            <label class="soltar" for="pdfs" id="soltar">
                <b>Arraste os PDFs escaneados para cá</b>
                <span>ou clique para escolher os arquivos</span>
                <input id="pdfs" name="pdfs[]" type="file" accept="application/pdf,.pdf" multiple required>
            </label>
            <ul class="envios" id="envios" aria-live="polite"></ul>
            <details class="herda">
                <summary>O que este lote herda (opcional)</summary>
                <p class="ajuda">Se todos os arquivos são da mesma secretaria, classe ou ano, escolha aqui e a conferência já vem com isso preenchido.</p>
                <div class="grade2">
                    <div class="campo"><label for="fundo_id">Fundo (secretaria)</label><select id="fundo_id" name="fundo_id"><option value="">Descobrir na conferência</option>@foreach ($fundos as $f)<option value="{{ $f->id }}" @selected((int) old('fundo_id') === $f->id || $fundos->count() === 1)>{{ $f->sigla }} - {{ $f->nome_curto }}</option>@endforeach</select></div>
                    <div class="campo"><label for="classe_id">Classe</label><select id="classe_id" name="classe_id"><option value="">Descobrir na conferência</option>@foreach ($classes as $c)<option value="{{ $c->id }}" @selected((int) old('classe_id') === $c->id)>{{ $c->codigo }} {{ $c->nome }}</option>@endforeach</select></div>
                    <div class="campo"><label for="ano">Ano</label><input id="ano" name="ano" type="number" min="1800" max="{{ date('Y') }}" value="{{ old('ano') }}" placeholder="Descobrir na conferência"></div>
                </div>
            </details>
            <p><button type="submit" class="btn btn-primario" id="btn-enviar">Enviar para o OCR</button></p>
        </form>
    </section>

    <div class="esteira" role="list" aria-label="Etapas da digitalização">
        <section class="etapa" role="listitem" aria-labelledby="col-ocr">
            <h2 id="col-ocr">Lendo (OCR) <span>{{ $aguardando->count() }}</span></h2>
            @forelse ($aguardando as $c)
                <article class="ficha {{ $c->status === 'ocr_falhou' ? 'falhou' : '' }}">
                    <b class="nome">{{ $c->arquivo }}</b>
                    <small>{{ number_format($c->bytes / 1048576, 1, ',', '.') }} MB · enviado {{ $c->created_at?->diffForHumans(["options" => \Carbon\CarbonInterface::JUST_NOW]) }}@if ($c->enviadoPor) por {{ $c->enviadoPor->name }}@endif</small>
                    @if ($c->status === 'ocr_falhou')
                        <p class="erro">{{ $c->erro ?: 'O OCR falhou.' }}</p>
                        <div class="ficha-acoes">
                            <form method="post" action="{{ route('digitalizacao.ocr', $c) }}">@csrf<button type="submit" class="btn btn-sm btn-secundario">Tentar o OCR de novo</button></form>
                            <form method="post" action="{{ route('digitalizacao.descartar', $c) }}" data-confirmar="Descartar {{ $c->arquivo }}? O arquivo será apagado.">@csrf<button type="submit" class="btn btn-sm btn-secundario">Descartar</button></form>
                        </div>
                    @else
                        <span class="selo atencao">Lendo o texto…</span>
                    @endif
                </article>
            @empty
                <p class="vazio">Nada sendo lido agora.</p>
            @endforelse
        </section>

        <section class="etapa" role="listitem" aria-labelledby="col-conf">
            <h2 id="col-conf">Para conferir <span>{{ $paraConferir->count() }}</span></h2>
            @forelse ($paraConferir as $c)
                @php($achados = collect($c->sugestoes ?? [])->except(['folhas', 'nato_digital'])->count())
                <article class="ficha">
                    <b class="nome">{{ $c->sugestao('numero') ? 'Nº '.$c->sugestao('numero') : $c->arquivo }}</b>
                    <small>{{ \Illuminate\Support\Str::limit($c->sugestao('assunto') ?? $c->arquivo, 80) }}</small>
                    <small>{{ $c->paginas }} página(s) · {{ $achados }} campo(s) encontrado(s)</small>
                    @if ($c->sugestao('nato_digital'))<span class="selo marca">Nasceu digital</span>@endif
                    <div class="ficha-acoes"><a class="btn btn-sm btn-primario" href="{{ route('digitalizacao.conferencia', $c) }}">Conferir<span class="sr"> {{ $c->arquivo }}</span></a></div>
                </article>
            @empty
                <p class="vazio">Nada para conferir.</p>
            @endforelse
        </section>

        <section class="etapa" role="listitem" aria-labelledby="col-cert">
            <h2 id="col-cert">Certificação <span>{{ $certificacao->count() }}</span></h2>
            @forelse ($certificacao as $v)
                <article class="ficha">
                    <b class="nome">{{ $v->dossie->codigo }} · vol. {{ $v->numero_volume }}</b>
                    <small>{{ \Illuminate\Support\Str::limit($v->dossie->assunto, 80) }}</small>
                    @if ($v->status === 'capturado')
                        <span class="selo atencao">Aguardando o OCR</span>
                    @else
                        <small>Folhas: {{ $v->folhas_declaradas }} declaradas, {{ $v->folhas_lidas ?? '—' }} lidas · <a class="abrir" href="{{ route('leitor', $v->dossie->codigo) }}">Abrir<span class="sr"> {{ $v->dossie->codigo }}</span></a></small>
                        @if ($v->nato_digital)<span class="selo marca">Nasceu digital: a certificação pode ser dispensada</span>@endif
                        @if (! $podeCertificar)
                            <span class="selo">Aguarda a gestão do arquivo certificar</span>
                        @elseif ($v->contagemLiberada())
                            <form method="post" action="{{ route('captura.certificar', $v) }}">@csrf<input type="hidden" name="voltar" value="digitalizacao"><button type="submit" class="btn btn-sm btn-primario">Certificar<span class="sr"> {{ $v->dossie->codigo }} volume {{ $v->numero_volume }}</span></button></form>
                        @else
                            <form method="post" action="{{ route('captura.justificar', $v) }}" class="justificar">@csrf<input type="hidden" name="voltar" value="digitalizacao">
                                <label for="just-{{ $v->id }}">As folhas não batem: por quê?</label>
                                <input id="just-{{ $v->id }}" name="justificativa" required minlength="10" maxlength="1000" placeholder="Ex.: versos em branco não escaneados">
                                <button type="submit" class="btn btn-sm btn-secundario">Justificar</button></form>
                        @endif
                        @if ($podeCertificar)
                            <details class="sem-cert" @if ($v->nato_digital) open @endif>
                                <summary>Arquivar sem certificar</summary>
                                <form method="post" action="{{ route('captura.sem_certificacao', $v) }}">@csrf<input type="hidden" name="voltar" value="digitalizacao">
                                    <label for="motivo-{{ $v->id }}">Motivo</label>
                                    <select id="motivo-{{ $v->id }}" name="motivo" required>
                                        @foreach (\App\Models\Volume::MOTIVOS_SEM_CERTIFICACAO as $chave => $rotulo)<option value="{{ $chave }}" @selected($v->nato_digital ? $chave === 'nato_digital' : $chave === 'so_consulta')>{{ $rotulo }}</option>@endforeach
                                    </select>
                                    <label for="obs-{{ $v->id }}">Observação (opcional)</label>
                                    <input id="obs-{{ $v->id }}" name="observacao" maxlength="500">
                                    <p class="ajuda">Sem certificação, a cópia digital não substitui o papel: o original não pode ser descartado com base nela. Dá para certificar depois.</p>
                                    <button type="submit" class="btn btn-sm btn-secundario">Arquivar sem certificar<span class="sr"> {{ $v->dossie->codigo }} volume {{ $v->numero_volume }}</span></button>
                                </form>
                            </details>
                        @endif
                    @endif
                </article>
            @empty
                <p class="vazio">Nada aguardando certificação.</p>
            @endforelse
        </section>

        <section class="etapa" role="listitem" aria-labelledby="col-ok">
            <h2 id="col-ok">Concluído <span>{{ $concluidos->count() }}</span></h2>
            @forelse ($concluidos as $v)
                <article class="ficha {{ $v->certificado() ? 'ok' : 'sem' }}">
                    <b class="nome">{{ $v->dossie->codigo }} · vol. {{ $v->numero_volume }}</b>
                    <small>{{ \Illuminate\Support\Str::limit($v->dossie->assunto, 80) }}</small>
                    <a class="abrir" href="{{ route('leitor', [$v->dossie->codigo, 'volume' => $v->numero_volume]) }}">Abrir no leitor<span class="sr"> {{ $v->dossie->codigo }} volume {{ $v->numero_volume }}</span></a>
                    @if ($v->certificado())
                        <small>Certificado {{ $v->certificado_em?->diffForHumans(["options" => \Carbon\CarbonInterface::JUST_NOW]) }}</small>
                    @else
                        <span class="selo marca" title="{{ $v->observacao_sem_certificacao }}">Sem certificação: {{ mb_strtolower(\App\Models\Volume::MOTIVOS_SEM_CERTIFICACAO[$v->motivo_sem_certificacao] ?? '') }}</span>
                        <small>Arquivado {{ $v->arquivado_em?->diffForHumans(["options" => \Carbon\CarbonInterface::JUST_NOW]) }}</small>
                        @if ($podeCertificar)
                            <form method="post" action="{{ route('captura.certificar', $v) }}">@csrf<input type="hidden" name="voltar" value="digitalizacao"><button type="submit" class="btn btn-sm btn-secundario">Certificar agora<span class="sr"> {{ $v->dossie->codigo }} volume {{ $v->numero_volume }}</span></button></form>
                        @endif
                    @endif
                </article>
            @empty
                <p class="vazio">Os volumes certificados aparecem aqui.</p>
            @endforelse
        </section>
    </div>
</section>
<script src="@ativo('js/digitalizacao.js')" defer></script>
@endsection
