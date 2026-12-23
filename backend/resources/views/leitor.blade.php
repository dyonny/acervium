@extends('layouts.app')

@php
    $titulo = ($dossie->natureza === 'processo' ? 'Processo ' : 'Documento ').($dossie->numero ?: $dossie->codigo);
    $rotuloStatus = ['capturado' => 'Aguardando OCR', 'em_conferencia' => 'Aguardando certificação', 'certificado' => 'Certificado', 'sem_certificacao' => 'Sem certificação', 'bloqueado' => 'Bloqueado'];
    $seloStatus = ['capturado' => 'atencao', 'em_conferencia' => 'atencao', 'certificado' => 'ok', 'sem_certificacao' => 'marca', 'bloqueado' => 'critico'];
    $sigilo = ['publico' => ['Público', 'ok'], 'restrito' => ['Restrito', 'atencao'], 'sigiloso' => ['Sigiloso', 'critico']][$dossie->sigilo] ?? [$dossie->sigilo, ''];
    $indice = max(0, (int) $folhas->search(fn ($f) => $f['folha'] === $folhaInicial));
    $atual = $folhas[$indice] ?? null;
    $pdf = $versaoAssinada ? route('leitor.assinado', [$dossie->codigo, $volume->numero_volume])
        : ($temPdf ? route('leitor.pdf', [$dossie->codigo, $volume->numero_volume]) : null);
    // Quem escolheu ver o original continua nele ao trocar de folha ou de peça.
    $extra = $temAssinada && ! $versaoAssinada ? ['versao' => 'original'] : [];
    $rotuloFolha = fn ($f) => ($f['assinaturas'] ?? false) ? $f['rotulo'] : 'Folha '.$f['folha'].($f['lado'] === 'verso' ? ' verso' : '');
@endphp

@section('titulo', $titulo)

@section('conteudo')
<section class="leitor" id="leitor" aria-labelledby="t-leitor"
    data-folhas='@json($folhas)' data-indice="{{ $indice }}" data-pdf="{{ $pdf }}" data-termo="{{ $termo }}"
    data-texto="{{ route('leitor.texto', [$dossie->codigo, $volume->numero_volume, '__ORDEM__']) }}">
    <p class="proc-cam">Acervo › {{ $dossie->fundo?->sigla }} · {{ $dossie->fundo?->nome_curto }} › {{ $dossie->classe?->codigo }} {{ $dossie->classe?->nome }} › <b>{{ $dossie->codigo }}</b>
        <span class="selo {{ $sigilo[1] }}">{{ $sigilo[0] }}</span></p>
    <div class="leitor-cab">
        <div>
            <h1 id="t-leitor">{{ $titulo }}</h1>
            <p class="ajuda">{{ $dossie->assunto }}@if ($dossie->interessado) · Interessado: {{ $dossie->interessado }}@endif · {{ $dossie->ano }}</p>
        </div>
        <div class="acoes">
            @if ($temAssinada)
                <nav class="versoes" aria-label="Versão do PDF">
                    <a href="{{ route('leitor', [$dossie->codigo, 'volume' => $volume->numero_volume]) }}" @if ($versaoAssinada) aria-current="page" @endif>Versão assinada</a>
                    <a href="{{ route('leitor', [$dossie->codigo, 'volume' => $volume->numero_volume, 'versao' => 'original']) }}" @if (! $versaoAssinada) aria-current="page" @endif>Original certificado</a>
                </nav>
            @endif
            <button type="button" class="btn btn-secundario btn-sm" id="tela-cheia" aria-pressed="false" hidden>Tela cheia</button>
            <a class="btn btn-secundario btn-sm" href="{{ url()->previous() !== url()->current() ? url()->previous() : route('inicio') }}">Voltar</a>
        </div>
    </div>

    <div class="proc">
        <aside class="proc-lado cartao" aria-label="Estrutura do processo">
            <h2 id="t-vols">Volumes</h2>
            <ul class="proc-lista" aria-labelledby="t-vols">
                @foreach ($dossie->volumes as $v)
                    <li><a href="{{ route('leitor', [$dossie->codigo, 'volume' => $v->numero_volume]) }}" @if ($v->id === $volume->id) aria-current="true" @endif>
                        <span><b>Volume {{ $v->numero_volume }}</b><small>fl. {{ $v->folha_inicial }}–{{ $v->folha_final }}</small></span>
                        <span class="selo {{ $seloStatus[$v->status] ?? '' }}">{{ $rotuloStatus[$v->status] ?? $v->status }}</span></a></li>
                @endforeach
            </ul>
            <h2 id="t-pecas">Peças do volume {{ $volume->numero_volume }}</h2>
            @if ($volume->pecas->isEmpty())
                <p class="vazio">Nenhuma peça marcada neste volume.</p>
            @else
                <ol class="proc-lista" aria-labelledby="t-pecas">
                    @foreach ($volume->pecas->sortBy('pagina_inicial') as $p)
                        <li><a href="{{ route('leitor', [$dossie->codigo, 'volume' => $volume->numero_volume, 'folha' => $p->pagina_inicial] + $extra) }}" data-ir-folha="{{ $p->pagina_inicial }}">
                            <span><b>{{ $p->titulo }}</b></span><small>fl. {{ $p->pagina_inicial === $p->pagina_final ? $p->pagina_inicial : $p->pagina_inicial.'–'.$p->pagina_final }}</small></a></li>
                    @endforeach
                </ol>
            @endif
        </aside>

        <section class="proc-visor" aria-label="Visualizador do volume {{ $volume->numero_volume }}">
            @if (! $pdf)
                <div class="cartao"><p class="vazio">O PDF deste volume ainda não está disponível (aguardando captura ou OCR).</p></div>
            @else
                <div class="visor-barra">
                    <a class="btn btn-secundario btn-sm" id="fl-ant" href="{{ $indice > 0 ? route('leitor', [$dossie->codigo, 'volume' => $volume->numero_volume, 'folha' => $folhas[$indice - 1]['folha']] + $extra) : '#' }}" @if ($indice === 0) aria-disabled="true" @endif>‹ Anterior</a>
                    <span class="visor-pos" id="visor-pos" aria-live="polite">
                        @if ($atual)<b>{{ $rotuloFolha($atual) }}</b> · página {{ $atual['ordem'] }} do PDF @else Volume {{ $volume->numero_volume }} @endif
                    </span>
                    <a class="btn btn-secundario btn-sm" id="fl-prox" href="{{ $indice < $folhas->count() - 1 ? route('leitor', [$dossie->codigo, 'volume' => $volume->numero_volume, 'folha' => $folhas[$indice + 1]['folha']] + $extra) : '#' }}" @if ($indice >= $folhas->count() - 1) aria-disabled="true" @endif>Próxima ›</a>
                    <form class="visor-ir" method="get" action="{{ route('leitor', $dossie->codigo) }}" id="ir-folha">
                        <input type="hidden" name="volume" value="{{ $volume->numero_volume }}">
                        @if ($extra)<input type="hidden" name="versao" value="original">@endif
                        <label for="folha" class="sr">Ir para a folha</label>
                        <input id="folha" name="folha" inputmode="numeric" placeholder="Folha" size="6">
                        <button type="submit" class="btn btn-secundario btn-sm">Ir</button>
                    </form>
                </div>
                <iframe class="visor-pdf" id="visor-pdf" src="{{ $pdf }}#page={{ $atual['ordem'] ?? 1 }}" title="{{ $versaoAssinada ? 'Versão assinada do' : 'PDF do' }} volume {{ $volume->numero_volume }} de {{ $dossie->codigo }}"></iframe>
                <div class="visor-tags" id="visor-tags">
                    @if ($atual && $atual['conf'] !== null)<span class="selo {{ $atual['conf'] < 0.9 ? 'atencao' : 'ok' }}">OCR {{ round($atual['conf'] * 100) }}%</span>@endif
                </div>
                <details class="cartao visor-texto" id="visor-texto" @if ($termo) open @endif>
                    <summary>Texto do OCR desta folha</summary>
                    <pre class="ocr-texto" id="ocr-texto">Abra para carregar o texto.</pre>
                </details>
            @endif
        </section>

        <aside class="proc-meta cartao" aria-labelledby="t-meta">
            <h2>Situação</h2>
            <p><span class="selo {{ $seloStatus[$volume->status] ?? '' }}">{{ $rotuloStatus[$volume->status] ?? $volume->status }}</span></p>
            @if ($volume->certificado())
                <dl class="meta-lista">
                    <dt>Certificado em</dt><dd>{{ $volume->certificado_em?->format('d/m/Y H:i') }}</dd>
                    <dt>Assinatura</dt><dd>{{ ($volume->assinatura_info['tipo'] ?? '') === 'teste' ? 'Teste (sem ICP-Brasil)' : ($volume->assinatura_info['tipo'] ?? '—') }}</dd>
                    <dt>Hash SHA-256</dt><dd class="mono" title="{{ $volume->hash_sha256 }}">{{ \Illuminate\Support\Str::limit((string) $volume->hash_sha256, 20) }}</dd>
                </dl>
            @elseif ($volume->semCertificacao())
                <p class="ajuda">{{ \App\Models\Volume::MOTIVOS_SEM_CERTIFICACAO[$volume->motivo_sem_certificacao] ?? '' }}@if ($volume->observacao_sem_certificacao). {{ $volume->observacao_sem_certificacao }}@endif</p>
                <p class="ajuda">Sem certificação, esta cópia não substitui o papel.</p>
            @endif
            <dl class="meta-lista">
                <dt>Folhas</dt><dd>{{ $volume->folhas_declaradas }} declaradas, {{ $volume->folhas_lidas ?? '—' }} lidas</dd>
                @if ($volume->ocr_motor)<dt>OCR</dt><dd>{{ $volume->ocr_motor }}</dd>@endif
            </dl>
            <h2 id="t-assinaturas">Assinaturas</h2>
            @if (session('status'))<p class="aviso ok" role="status">{{ session('status') }}</p>@endif
            @foreach (['assinatura', 'desenho', 'senha', 'motivo', 'senha_cancelar'] as $campo)
                @error($campo)<p class="aviso erro" role="alert">{{ $message }}</p>@enderror
            @endforeach
            @if ($assinaturas->isEmpty())
                <p class="ajuda">Nenhuma assinatura neste volume.</p>
            @else
                <ul class="assin-lista">
                    @foreach ($assinaturas as $a)
                        <li><b>{{ $a->nome }}</b><span>{{ $a->papel }} · {{ $a->assinado_em->format('d/m/Y H:i') }}</span>
                            @if ($podeCancelar[$a->id] ?? false)
                                <details class="assin-cancelar">
                                    <summary>Cancelar assinatura</summary>
                                    <form method="post" action="{{ route('leitor.assinatura.cancelar', [$dossie->codigo, $volume->numero_volume, $a->id]) }}">
                                        @csrf
                                        <p class="ajuda">A assinatura não é apagada: fica no histórico como cancelada, e a conferência pelo QR passa a mostrar o cancelamento.{{ $a->usuario_id === auth()->id() ? ' Depois você pode assinar de novo.' : '' }}</p>
                                        <div class="campo">
                                            <label for="motivo-{{ $a->id }}">Motivo do cancelamento</label>
                                            <textarea name="motivo" id="motivo-{{ $a->id }}" rows="2" minlength="5" maxlength="500" required></textarea>
                                        </div>
                                        <div class="campo">
                                            <label for="senha-cancelar-{{ $a->id }}">Sua senha, para confirmar</label>
                                            <input type="password" name="senha_cancelar" id="senha-cancelar-{{ $a->id }}" autocomplete="current-password" required>
                                        </div>
                                        <button type="submit" class="btn btn-secundario btn-sm">Cancelar a assinatura de {{ $a->nome }}</button>
                                    </form>
                                </details>
                            @endif
                        </li>
                    @endforeach
                </ul>
                @if ($versaoAssinada && $canceladasNaVersao->isNotEmpty())
                    <p class="aviso info">Esta versão ainda traz, na folha de assinaturas, {{ $canceladasNaVersao->count() === 1 ? 'a assinatura cancelada de' : 'as assinaturas canceladas de' }} {{ $canceladasNaVersao->pluck('nome')->join(', ', ' e ') }}. A conferência pelo QR mostra o cancelamento; a próxima assinatura gera uma versão sem {{ $canceladasNaVersao->count() === 1 ? 'ela' : 'elas' }}.</p>
                @endif
                <p class="assin-links">
                    @if ($versaoAssinada)
                        <a class="btn btn-secundario btn-sm" href="{{ route('leitor', [$dossie->codigo, 'volume' => $volume->numero_volume, 'folha' => 'assinaturas']) }}" data-ir-folha="assinaturas">Ver a folha de assinaturas</a>
                    @endif
                    <a class="btn btn-secundario btn-sm" href="{{ route('leitor.assinado', [$dossie->codigo, $volume->numero_volume]) }}" target="_blank" rel="noopener">Baixar versão assinada</a>
                </p>
            @endif
            @if ($canceladas->isNotEmpty())
                <details class="assin-canceladas">
                    <summary>Assinaturas canceladas ({{ $canceladas->count() }})</summary>
                    <ul class="assin-lista">
                        @foreach ($canceladas as $c)
                            <li><b>{{ $c->nome }}</b><span>{{ $c->papel }} · assinada em {{ $c->assinado_em->format('d/m/Y H:i') }} · cancelada em {{ $c->cancelada_em->format('d/m/Y H:i') }}</span><span>Motivo: {{ $c->motivo_cancelamento }}</span></li>
                        @endforeach
                    </ul>
                </details>
            @endif
            @if ($podeAssinar)
                <p><button type="button" class="btn btn-destaque btn-sm" id="assin-abrir" hidden>Assinar este volume</button></p>
                <dialog class="assin-janela" id="assin-janela" aria-labelledby="assin-titulo">
                    <form method="post" action="{{ route('leitor.assinar', [$dossie->codigo, $volume->numero_volume]) }}" id="assin-form">
                        @csrf
                        <h2 id="assin-titulo">Assinar {{ $dossie->codigo }}, volume {{ $volume->numero_volume }}</h2>
                        <p class="ajuda">Desenhe sua assinatura com o dedo, a caneta ou o mouse. O PDF certificado não muda: o sistema gera uma versão assinada, com a folha de assinaturas no fim e um QR para conferência.</p>
                        <canvas class="assin-quadro" id="assin-quadro" width="900" height="300" aria-label="Quadro para desenhar a assinatura"></canvas>
                        <p class="assin-linha"><span>{{ auth()->user()->name }} · {{ \App\Servicos\Assinatura\AssinaturaToque::papel(auth()->user()) }}</span>
                            <button type="button" class="btn btn-secundario btn-sm" id="assin-limpar">Limpar</button></p>
                        <input type="hidden" name="desenho" id="assin-desenho">
                        <div class="campo">
                            <label for="assin-senha">Sua senha, para confirmar</label>
                            <input type="password" name="senha" id="assin-senha" autocomplete="current-password" required>
                        </div>
                        <p class="aviso erro" id="assin-erro" role="alert" hidden></p>
                        <div class="assin-acoes">
                            <button type="button" class="btn btn-secundario" id="assin-cancelar">Cancelar</button>
                            <button type="submit" class="btn btn-destaque" id="assin-confirmar">Confirmar assinatura</button>
                        </div>
                    </form>
                </dialog>
            @elseif (! \App\Servicos\Assinatura\AssinaturaToque::aceitaAssinatura($volume))
                <p class="ajuda">Só volumes certificados ou arquivados sem certificação podem ser assinados.</p>
            @endif
            <h2 id="t-meta">Metadados (Decreto 10.278)</h2>
            <dl class="meta-lista">
                @foreach ($metadados as $rotulo => $valor)
                    <dt>{{ $rotulo }}</dt><dd>{{ $valor instanceof \DateTimeInterface ? $valor->format('d/m/Y H:i') : (filled($valor) ? \Illuminate\Support\Str::limit((string) $valor, 90) : '—') }}</dd>
                @endforeach
            </dl>
        </aside>
    </div>
</section>
<script src="@ativo('js/leitor.js')" defer></script>
@if ($podeAssinar)<script src="@ativo('js/assinatura.js')" defer></script>@endif
@endsection
