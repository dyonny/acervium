<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Models\Classe;
use App\Models\Dossie;
use App\Models\Fundo;
use App\Support\Acesso;
use App\Support\OrgaoAtual;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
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
