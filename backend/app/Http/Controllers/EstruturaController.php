<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Models\Classe;
use App\Models\Dossie;
use App\Models\Fundo;
use App\Servicos\Captura\ImportarClasses;
use App\Support\Menu;
use App\Support\OrgaoAtual;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Estrutura do acervo do órgão (gestora e admin): fundos e plano de classificação com a tabela de
 * temporalidade. É o que o envio de documentos usa para criar dossiês. Fundo ou classe já usados por algum
 * dossiê não trocam de sigla/código (nem de prazos, no caso da classe), para não mudar o que já foi classificado.
 */
class EstruturaController extends Controller
{
    public function index(Request $request): View
    {
        $orgao = $this->autorizar($request);

        return view('estrutura', [
            'fundos' => Fundo::query()->where('orgao_id', $orgao)->withCount('dossies')->orderBy('sigla')->get(),
            'classes' => Classe::query()->where('orgao_id', $orgao)->withCount('dossies')->with('pai:id,codigo')->orderBy('codigo')->get(),
            'editarFundo' => $request->integer('fundo') ? Fundo::query()->where('orgao_id', $orgao)->find($request->integer('fundo')) : null,
            'editarClasse' => $request->integer('classe') ? Classe::query()->where('orgao_id', $orgao)->find($request->integer('classe')) : null,
        ]);
    }

    public function salvarFundo(Request $request): RedirectResponse
    {
        $orgao = $this->autorizar($request);
        $d = $request->validate($this->regrasFundo($orgao, null));
        $fundo = Fundo::query()->create(['orgao_id' => $orgao, 'sigla' => mb_strtoupper($d['sigla']), 'nome' => $d['nome'],
            'nome_curto' => ($d['nome_curto'] ?? null) ?: $d['nome'], 'ativa' => true]);
        Auditoria::registrar($request->user()->id, 'estrutura.fundo_criado', 'fundo:'.$fundo->id, ['sigla' => $fundo->sigla], $request->ip(), $request->userAgent());

        return redirect()->route('estrutura')->with('status', "Fundo {$fundo->sigla} cadastrado.");
    }

    public function atualizarFundo(Request $request, Fundo $fundo): RedirectResponse
    {
        $orgao = $this->autorizar($request);
        abort_unless($fundo->orgao_id === $orgao, 404);
        $d = $request->validate($this->regrasFundo($orgao, $fundo));
        $usado = Dossie::query()->where('fundo_id', $fundo->id)->exists();
        $fundo->update(['nome' => $d['nome'], 'nome_curto' => ($d['nome_curto'] ?? null) ?: $d['nome'], 'ativa' => $request->boolean('ativa')]
            + ($usado ? [] : ['sigla' => mb_strtoupper($d['sigla'])]));
        Auditoria::registrar($request->user()->id, 'estrutura.fundo_alterado', 'fundo:'.$fundo->id, ['sigla' => $fundo->sigla, 'ativa' => $fundo->ativa], $request->ip(), $request->userAgent());

        return redirect()->route('estrutura')->with('status', "Fundo {$fundo->sigla} atualizado.");
    }

    public function salvarClasse(Request $request): RedirectResponse
    {
        $orgao = $this->autorizar($request);
        $d = $request->validate($this->regrasClasse($orgao, null));
        $classe = Classe::query()->create($this->camposClasse($orgao, $d, $request));
        Auditoria::registrar($request->user()->id, 'estrutura.classe_criada', 'classe:'.$classe->id, ['codigo' => $classe->codigo], $request->ip(), $request->userAgent());

        return redirect()->route('estrutura')->with('status', "Classe {$classe->codigo} cadastrada.");
    }

    public function atualizarClasse(Request $request, Classe $classe): RedirectResponse
    {
        $orgao = $this->autorizar($request);
        abort_unless($classe->orgao_id === $orgao, 404);
        if (Dossie::query()->where('classe_id', $classe->id)->exists()) {
            // Classe em uso: só o nome muda; código e prazos ficam como estavam na classificação dos dossiês.
            $d = $request->validate(['nome' => ['required', 'string', 'max:160']]);
            $classe->update(['nome' => $d['nome']]);
        } else {
            $d = $request->validate($this->regrasClasse($orgao, $classe));
            $classe->update($this->camposClasse($orgao, $d, $request));
        }
        Auditoria::registrar($request->user()->id, 'estrutura.classe_alterada', 'classe:'.$classe->id, ['codigo' => $classe->codigo], $request->ip(), $request->userAgent());

        return redirect()->route('estrutura')->with('status', "Classe {$classe->codigo} atualizada.");
    }

    public function importarClasses(Request $request, ImportarClasses $importar): RedirectResponse
    {
        $orgao = $this->autorizar($request);
        $request->validate(['planilha' => ['required', 'file', 'max:2048', 'mimes:csv,txt']]);
        $r = $importar->importar($orgao, (string) file_get_contents($request->file('planilha')->getRealPath()));
        if ($r['erros'] !== []) {
            return redirect()->route('estrutura')->withErrors(['planilha' => 'Nada foi importado. Corrija a planilha: '.implode(' ', array_slice($r['erros'], 0, 10))]);
        }
        Auditoria::registrar($request->user()->id, 'estrutura.classes_importadas', null, ['criadas' => $r['criadas'], 'ja_existiam' => $r['existentes']], $request->ip(), $request->userAgent());

        return redirect()->route('estrutura')->with('status', "{$r['criadas']} classe(s) importada(s)".($r['existentes'] ? "; {$r['existentes']} já existiam e ficaram como estavam." : '.'));
    }

    private function autorizar(Request $request): int
    {
        abort_unless(Menu::permite($request->user(), 'estrutura'), 403);

        return OrgaoAtual::exigir($request->user());
    }

    private function regrasFundo(int $orgao, ?Fundo $fundo): array
    {
        return [
            'sigla' => ['required', 'string', 'max:12', 'regex:/^[A-Za-z0-9-]+$/', Rule::unique('fundos', 'sigla')->where('orgao_id', $orgao)->ignore($fundo?->id)],
            'nome' => ['required', 'string', 'max:180'],
            'nome_curto' => ['nullable', 'string', 'max:80'],
        ];
    }

    private function regrasClasse(int $orgao, ?Classe $classe): array
    {
        return [
            'codigo' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9.-]+$/', Rule::unique('classes', 'codigo')->where('orgao_id', $orgao)->ignore($classe?->id)],
            'nome' => ['required', 'string', 'max:160'],
            'pai' => ['nullable', 'string', Rule::exists('classes', 'codigo')->where('orgao_id', $orgao)],
            'prazo_corrente_anos' => ['nullable', 'integer', 'min:0', 'max:200'],
            'prazo_intermediario_anos' => ['nullable', 'integer', 'min:0', 'max:200'],
            'evento_contagem' => ['nullable', 'string', 'max:120'],
            'prazo_descricao' => ['nullable', 'string', 'max:120'],
            'destinacao' => ['required', Rule::in(Classe::DESTINACOES)],
        ];
    }

    private function camposClasse(int $orgao, array $d, Request $request): array
    {
        $pai = filled($d['pai'] ?? null) ? Classe::query()->where('orgao_id', $orgao)->where('codigo', $d['pai'])->value('id') : null;

        return ['orgao_id' => $orgao, 'codigo' => $d['codigo'], 'nome' => $d['nome'], 'pai_id' => $pai,
            'prazo_corrente_anos' => $d['prazo_corrente_anos'] ?? null, 'prazo_intermediario_anos' => $d['prazo_intermediario_anos'] ?? null,
            'evento_contagem' => $d['evento_contagem'] ?? null, 'prazo_descricao' => $d['prazo_descricao'] ?? null,
            'destinacao' => $d['destinacao'], 'valor_historico' => $request->boolean('valor_historico')];
    }
}
