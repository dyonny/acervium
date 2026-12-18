<?php

namespace App\Http\Controllers;

use App\Busca\BuscaFolhas;
use App\Models\Auditoria;
use App\Models\Classe;
use App\Models\Dossie;
use App\Models\Fundo;
use App\Models\Volume;
use App\Support\Acesso;
use App\Support\OrgaoAtual;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Acervo › Processos (protótipo, aba "Processos"): processos e documentos com volumes, peças e folhas, cada um levando
 * ao leitor. Só aparece o que o perfil pode abrir (Acesso::aplicarDossies: órgão, sigilo do perfil e secretaria).
 */
class AcervoController extends Controller
{
    /** Situação do dossiê, tirada dos volumes. */
    public const SITUACOES = [
        'certificado' => 'Certificado',
        'aguardando' => 'Em andamento',
        'sem_certificacao' => 'Sem certificação',
        'bloqueado' => 'Bloqueado',
    ];

    /** Quantos volumes o explorador carrega de uma vez (acima disso, os filtros de Processos dão conta). */
    public const LIMITE_EXPLORADOR = 5000;

    /**
     * Acervo › Documentos (protótipo, tela "acervo"): explorador com pastas Secretaria › Série › Ano, filtros com
     * contagem, visões salvas, gráfico por ano, lista e prévia, teclado e Tela cheia. Cada item é um volume que o perfil
     * pode abrir; os dados vão na própria página e o navegador filtra sem nova consulta.
     */
    public function explorar(Request $request): View
    {
        $usuario = $request->user();
        $orgao = OrgaoAtual::exigir($usuario);

        $volumes = Volume::query()
            ->join('dossies', 'dossies.id', '=', 'volumes.dossie_id')
            ->whereIn('volumes.dossie_id', Acesso::aplicarDossies(Dossie::query(), $usuario)->select('dossies.id'))
            ->with(['dossie' => fn ($q) => $q->withCount('volumes')->with(['fundo:id,sigla,nome_curto', 'classe:id,codigo,nome,prazo_descricao,destinacao', 'caixa:id,codigo,deposito'])])
            ->orderByDesc('dossies.ano')->orderBy('dossies.codigo')->orderBy('volumes.numero_volume')
            ->limit(self::LIMITE_EXPLORADOR + 1)
            ->get(['volumes.*']);
        $cortado = $volumes->count() > self::LIMITE_EXPLORADOR;
        $volumes = $volumes->take(self::LIMITE_EXPLORADOR);

        Auditoria::registrar($usuario->id, 'acervo.explorado', null, ['quantidade' => $volumes->count()], $request->ip(), $request->userAgent());

        $itens = $volumes->map(function (Volume $v) {
            $d = $v->dossie;

            return [
                'i' => $v->id,
                'c' => $d->codigo,
                'v' => $v->numero_volume,
                'nv' => $d->volumes_count,
                'nat' => $d->natureza,
                'num' => $d->numero,
                't' => $v->meta_titulo ?: $d->assunto,
                'as' => $d->assunto,
                'int' => $d->interessado,
                'tp' => $v->meta_tipo_documental ?: 'Sem tipo informado',
                'ci' => $d->classe_id,
                'cl' => trim(($d->classe?->codigo ?? '').' '.($d->classe?->nome ?? '')),
                'sec' => $d->fundo?->sigla ?? '—',
                'secn' => $d->fundo?->nome_curto ?? '—',
                'ano' => $d->ano,
                'pg' => (int) ($v->folhas_lidas ?: $v->folhas_declaradas),
                'st' => $v->status,
                'sig' => $d->sigilo,
                'cx' => $d->caixa?->codigo,
                'dep' => $d->caixa?->deposito,
                'prazo' => $d->classe?->prazo_descricao,
                'dest' => $d->classe?->destinacao,
                'u' => route('leitor', [$d->codigo, 'volume' => $v->numero_volume]),
                'tx' => route('leitor.texto', [$d->codigo, $v->numero_volume, 1]),
            ];
        })->values();

        return view('acervo', [
            'dados' => ['itens' => $itens, 'cortado' => $cortado, 'limite' => self::LIMITE_EXPLORADOR, 'anoAtual' => (int) now()->year],
            'fundos' => Fundo::query()->where('orgao_id', $orgao)->orderBy('nome_curto')->get(['sigla', 'nome_curto']),
        ]);
    }

    public function processos(Request $request): View
    {
        $usuario = $request->user();
        $orgao = OrgaoAtual::exigir($usuario);
        $filtros = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'fundo' => ['nullable', 'integer'],
            'classe' => ['nullable', 'integer'],
            'ano' => ['nullable', 'integer', 'between:1800,2100'],
            'situacao' => ['nullable', 'in:'.implode(',', array_keys(self::SITUACOES))],
            'acesso' => ['nullable', 'in:publico,restrito,sigiloso'],
        ]);

        $consulta = Acesso::aplicarDossies(Dossie::query(), $usuario);
        $base = clone $consulta;
        $this->filtrar($consulta, $filtros);

        $dossies = $consulta->with(['fundo:id,sigla,nome_curto', 'classe:id,codigo,nome', 'volumes:id,dossie_id,status'])
            ->withCount('volumes')->withSum('volumes', 'folhas_declaradas')
            ->orderByDesc('ano')->orderBy('codigo')
            ->paginate(50)->withQueryString();

        Auditoria::registrar($usuario->id, 'dossies.listado', null, ['quantidade' => $dossies->total(), 'tela' => 'acervo', 'filtros' => array_filter($filtros, fn ($v) => $v !== null && $v !== '')], $request->ip(), $request->userAgent());

        $idsClasse = (clone $base)->select('classe_id')->distinct()->pluck('classe_id');

        return view('acervo-processos', [
            'dossies' => $dossies,
            'filtros' => $filtros,
            'fundos' => Fundo::query()->where('orgao_id', $orgao)->orderBy('nome_curto')->get(['id', 'sigla', 'nome_curto']),
            'classes' => Classe::query()->whereIn('id', $idsClasse)->orderBy('codigo')->get(['id', 'codigo', 'nome']),
            'anos' => (clone $base)->select('ano')->distinct()->orderByDesc('ano')->pluck('ano'),
            'totalVisivel' => (clone $base)->count(),
        ]);
    }

    /**
     * Acervo › Busca nas folhas (protótipo, tela "busca"): procura no texto do OCR de cada folha. Cada resultado aponta
     * a folha e abre o leitor nela, com o termo em destaque. A permissão entra antes de casar o texto (BuscaFolhas).
     */
    public function buscar(Request $request, BuscaFolhas $busca): View
    {
        $usuario = $request->user();
        $orgao = OrgaoAtual::exigir($usuario);
        $filtros = $request->validate([
            'q' => ['nullable', 'string', 'min:2', 'max:200'],
            'fundo' => ['nullable', 'integer', Rule::exists('fundos', 'id')->where('orgao_id', $orgao)],
            'ano' => ['nullable', 'integer', 'between:1800,2100'],
        ], [], ['q' => 'termo', 'fundo' => 'secretaria']);
        $q = trim((string) ($filtros['q'] ?? ''));

        $resultado = null;
        if ($q !== '') {
            $resultado = $busca->buscar($usuario, $q, ['secretaria' => $filtros['fundo'] ?? null, 'ano' => $filtros['ano'] ?? null]);
            // Números do termo (CPF, RG) são mascarados na trilha de auditoria, como na API.
            Auditoria::registrar($usuario->id, 'busca.folhas', null, ['termo' => preg_replace('/\d/', '#', mb_substr($q, 0, 120)), 'total' => $resultado['total'], 'tela' => 'acervo'], $request->ip(), $request->userAgent());
        }

        return view('acervo-busca', [
            'q' => $q,
            'filtros' => $filtros,
            'resultado' => $resultado,
            'fundos' => Fundo::query()->where('orgao_id', $orgao)->orderBy('nome_curto')->get(['id', 'nome_curto']),
        ]);
    }

    /** Situação de um dossiê a partir dos volumes (o pior estado manda). */
    public static function situacao(Dossie $dossie): string
    {
        $status = $dossie->volumes->pluck('status');
        if ($status->contains('bloqueado')) {
            return 'bloqueado';
        }
        if ($status->isEmpty() || $status->contains(fn ($s) => in_array($s, ['capturado', 'em_conferencia'], true))) {
            return 'aguardando';
        }

        return $status->contains('sem_certificacao') ? 'sem_certificacao' : 'certificado';
    }

    private function filtrar(Builder $consulta, array $filtros): void
    {
        if (filled($filtros['q'] ?? null)) {
            $termo = '%'.addcslashes(trim($filtros['q']), '\\%_').'%';
            $consulta->where(fn (Builder $q) => $q->where('codigo', 'like', $termo)->orWhere('numero', 'like', $termo)
                ->orWhere('assunto', 'like', $termo)->orWhere('interessado', 'like', $termo));
        }
        foreach (['fundo' => 'fundo_id', 'classe' => 'classe_id', 'ano' => 'ano', 'acesso' => 'sigilo'] as $campo => $coluna) {
            if (filled($filtros[$campo] ?? null)) {
                $consulta->where($coluna, $filtros[$campo]);
            }
        }
        match ($filtros['situacao'] ?? null) {
            'bloqueado' => $consulta->whereHas('volumes', fn ($v) => $v->where('status', 'bloqueado')),
            'aguardando' => $consulta->where(fn ($q) => $q->whereHas('volumes', fn ($v) => $v->whereIn('status', ['capturado', 'em_conferencia']))->orWhereDoesntHave('volumes'))
                ->whereDoesntHave('volumes', fn ($v) => $v->where('status', 'bloqueado')),
            'sem_certificacao' => $consulta->whereHas('volumes', fn ($v) => $v->where('status', 'sem_certificacao'))
                ->whereDoesntHave('volumes', fn ($v) => $v->whereIn('status', ['capturado', 'em_conferencia', 'bloqueado'])),
            'certificado' => $consulta->whereHas('volumes')
                ->whereDoesntHave('volumes', fn ($v) => $v->where('status', '!=', 'certificado')),
            default => null,
        };
    }
}
