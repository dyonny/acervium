<?php

namespace App\Http\Controllers;

use App\Exceptions\RegraArquivistica;
use App\Models\Auditoria;
use App\Models\ContatoCliente;
use App\Models\Contrato;
use App\Models\DocumentoImplantacao;
use App\Models\EtapaImplantacao;
use App\Models\LocalArmazenamento;
use App\Models\Orgao;
use App\Models\PacoteExportacao;
use App\Models\Plano;
use App\Servicos\Plataforma\Clientes;
use App\Servicos\Plataforma\PainelPlataforma;
use App\Servicos\Plataforma\Preservacao;
use App\Support\Modulos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Painel da plataforma (equipe que opera o Acervium): lista de clientes, cadastro, contrato e plano, módulos,
 * contatos, implantação, preservação digital, uso e encerramento. Mostra números e configuração, nunca o
 * conteúdo dos documentos dos clientes. Cada mudança vai para a auditoria do cliente.
 */
class PlataformaController extends Controller
{
    public const ABAS = [
        'cadastro' => 'Cadastro',
        'contrato' => 'Contrato e plano',
        'modulos' => 'Módulos',
        'implantacao' => 'Implantação',
        'preservacao' => 'Preservação digital',
        'uso' => 'Uso',
        'encerramento' => 'Encerramento',
    ];

    public function __construct(private Clientes $clientes, private PainelPlataforma $painel, private Preservacao $preservacao)
    {
    }

    public function painel(): View
    {
        $resumos = Orgao::query()->orderBy('nome')->get()->map(fn (Orgao $o) => $this->painel->resumo($o));

        return view('plataforma.painel', ['resumos' => $resumos]);
    }

    /** Pedidos de proposta do site público (POST /proposta), do mais novo para o mais antigo. */
    public function propostas(Request $request): View
    {
        $pedidos = \App\Models\PedidoProposta::query()->latest('id')->paginate(30);
        // Dados pessoais de quem pediu proposta: a consulta fica na trilha (uma vez a cada 10 minutos por pessoa).
        if (\Illuminate\Support\Facades\Cache::add('auditoria:propostas:'.$request->user()->id, true, 600)) {
            Auditoria::registrar($request->user()->id, 'plataforma.propostas_consultadas', null, ['pagina' => $pedidos->currentPage()], $request->ip(), $request->userAgent());
        }

        return view('plataforma.propostas', [
            'pedidos' => $pedidos,
            'total' => \App\Models\PedidoProposta::query()->count(),
            'ultimos30' => \App\Models\PedidoProposta::query()->where('created_at', '>=', now()->subDays(30))->count(),
            'semAviso' => \App\Models\PedidoProposta::query()->whereNull('email_enviado_em')->count(),
            'retencaoDias' => (int) config('acervium.proposta_retencao_dias'),
        ]);
    }

    public function novo(): View
    {
        return view('plataforma.novo');
    }

    public function salvarCliente(Request $request): RedirectResponse
    {
        $dados = $request->validate($this->regrasCadastro(null));
        try {
            $orgao = $this->clientes->cadastrar($dados, $request->user());
        } catch (RegraArquivistica $e) {
            return redirect()->route('plataforma.novo')->withErrors(['regra' => $e->getMessage()])->withInput();
        }

        return redirect()->route('plataforma.cliente', $orgao)->with('status', 'Cliente cadastrado. As 8 etapas da implantação foram criadas; cadastre o contrato.');
    }

    public function cliente(Request $request, Orgao $orgao): View
    {
        $aba = array_key_exists((string) $request->query('aba', ''), self::ABAS) ? (string) $request->query('aba') : 'cadastro';
        $orgao->load(['contatos', 'etapas', 'documentosImplantacao', 'locais', 'contratos.plano', 'contratos.aditivos']);

        return view('plataforma.cliente', [
            'orgao' => $orgao,
            'aba' => $aba,
            'abas' => self::ABAS,
            'resumo' => $this->painel->resumo($orgao),
            'contrato' => $orgao->contratoVigente(),
            'planos' => Plano::query()->where('ativo', true)->orderBy('franquia_paginas_mes')->get(),
            'catalogo' => Modulos::CATALOGO,
            'efetivos' => Modulos::efetivos($orgao),
            'medicoes' => $orgao->medicoes()->reorder()->latest('medido_em')->limit(12)->get()->reverse()->values(),
            'verificacoes' => $orgao->verificacoes()->limit(10)->get(),
            'pacotes' => PacoteExportacao::query()->where('orgao_id', $orgao->id)->latest('id')->limit(10)->get(),
        ]);
    }

    public function atualizarCadastro(Request $request, Orgao $orgao): RedirectResponse
    {
        $dados = $request->validate($this->regrasCadastro($orgao) + ['situacao' => ['required', Rule::in(array_keys(Orgao::SITUACOES))]]);

        return $this->feito(fn () => $this->clientes->atualizarCadastro($orgao, $dados, $request->user()), $orgao, 'cadastro', 'Cadastro atualizado.');
    }

    public function salvarContrato(Request $request, Orgao $orgao): RedirectResponse
    {
        $dados = $request->validate([
            'contrato_id' => ['nullable', 'integer'],
            'plano_id' => ['required', 'integer', 'exists:planos,id'],
            'numero' => ['required', 'string', 'max:40'],
            'processo_licitatorio' => ['nullable', 'string', 'max:60'],
            'modalidade' => ['nullable', 'string', 'max:60'],
            'inicio' => ['required', 'date'],
            'fim' => ['required', 'date'],
            'forma_cobranca' => ['required', Rule::in(array_keys(Contrato::FORMAS_COBRANCA))],
            'valor_pagina' => ['nullable', 'numeric', 'min:0'],
            'valor_mensal' => ['nullable', 'numeric', 'min:0'],
            'franquia_paginas_mes' => ['nullable', 'integer', 'min:0'],
            'armazenamento_gb' => ['nullable', 'integer', 'min:1'],
            'usuarios' => ['nullable', 'integer', 'min:1'],
            'estacoes' => ['nullable', 'integer', 'min:0'],
            'observacoes' => ['nullable', 'string', 'max:2000'],
        ]);
        $existente = isset($dados['contrato_id']) ? Contrato::query()->where('orgao_id', $orgao->id)->findOrFail($dados['contrato_id']) : null;
        unset($dados['contrato_id']);

        return $this->feito(fn () => $this->clientes->salvarContrato($orgao, $dados + ['situacao' => 'vigente'], $request->user(), $existente),
            $orgao, 'contrato', $existente ? 'Contrato atualizado.' : 'Contrato cadastrado como vigente.');
    }

    public function aditivo(Request $request, Orgao $orgao): RedirectResponse
    {
        $dados = $request->validate([
            'numero' => ['required', 'string', 'max:40'], 'objeto' => ['required', 'string', 'max:255'],
            'nova_data_fim' => ['nullable', 'date'], 'assinado_em' => ['required', 'date'],
        ]);
        $contrato = $orgao->contratoVigente();
        if (! $contrato) {
            return redirect()->route('plataforma.cliente', [$orgao, 'aba' => 'contrato'])->withErrors(['regra' => 'O cliente não tem contrato vigente.']);
        }

        return $this->feito(fn () => $this->clientes->aditivo($contrato, $dados, $request->user()), $orgao, 'contrato', 'Aditivo registrado.');
    }

    public function modulos(Request $request, Orgao $orgao): RedirectResponse
    {
        $dados = $request->validate(['modulo' => ['array'], 'modulo.*' => ['nullable', Rule::in(['plano', 'ligado', 'desligado'])]]);
        $excecoes = [];
        foreach (array_keys(Modulos::CATALOGO) as $m) {
            $v = $dados['modulo'][$m] ?? 'plano';
            $excecoes[$m] = $v === 'plano' ? null : $v === 'ligado';
        }

        return $this->feito(fn () => $this->clientes->modulos($orgao, $excecoes, $request->user()), $orgao, 'modulos', 'Módulos atualizados.');
    }

    public function contato(Request $request, Orgao $orgao): RedirectResponse
    {
        $dados = $request->validate([
            'papel' => ['required', Rule::in(array_keys(ContatoCliente::PAPEIS))],
            'nome' => ['required', 'string', 'max:120'], 'email' => ['nullable', 'email', 'max:190'], 'telefone' => ['nullable', 'string', 'max:30'],
        ]);

        return $this->feito(fn () => $this->clientes->contato($orgao, $dados['papel'], $dados, $request->user()), $orgao, 'cadastro', 'Contato salvo.');
    }

    public function etapa(Request $request, Orgao $orgao, EtapaImplantacao $etapa): RedirectResponse
    {
        abort_unless($etapa->orgao_id === $orgao->id, 404);
        $dados = $request->validate([
            'previsto_em' => ['nullable', 'date'], 'realizado_em' => ['nullable', 'date'],
            'responsavel' => ['nullable', 'string', 'max:120'], 'observacao' => ['nullable', 'string', 'max:255'],
        ]);

        return $this->feito(fn () => $this->clientes->etapa($etapa, $dados, $request->user()), $orgao, 'implantacao', 'Etapa "'.$etapa->nome.'" atualizada.');
    }

    public function documento(Request $request, Orgao $orgao): RedirectResponse
    {
        $dados = $request->validate([
            'tipo' => ['required', Rule::in(array_keys(DocumentoImplantacao::TIPOS))], 'descricao' => ['required', 'string', 'max:255'],
            'numero' => ['nullable', 'string', 'max:60'], 'data' => ['nullable', 'date'],
        ]);

        return $this->feito(fn () => $this->clientes->documentoImplantacao($orgao, $dados, $request->user()), $orgao, 'implantacao', 'Documento registrado.');
    }

    public function local(Request $request, Orgao $orgao): RedirectResponse
    {
        $dados = $request->validate([
            'papel' => ['required', Rule::in(array_keys(LocalArmazenamento::PAPEIS))],
            'provedor' => ['required', 'string', 'max:80'], 'regiao' => ['required', 'string', 'max:60'],
            // Só o nome do bucket ou caminho: credencial nunca entra aqui (fica no .env do servidor).
            'endereco' => ['nullable', 'string', 'max:190', 'regex:/^[A-Za-z0-9._\-\/:]+$/', 'not_regex:/(key|secret|senha|password|token)/i'],
            'bloqueio_exclusao' => ['sometimes', 'boolean'], 'capacidade_gb' => ['nullable', 'integer', 'min:1'],
            'situacao' => ['required', Rule::in(array_keys(LocalArmazenamento::SITUACOES))],
            'ultimo_backup_em' => ['nullable', 'date'], 'ultimo_teste_restauracao_em' => ['nullable', 'date'],
        ]);
        $dados['bloqueio_exclusao'] = $request->boolean('bloqueio_exclusao');

        return $this->feito(fn () => $this->clientes->local($orgao, $dados['papel'], $dados, $request->user()), $orgao, 'preservacao', 'Local de armazenamento salvo.');
    }

    /** "Acessar" na lista de clientes: abre o sistema do cliente como administrador dele (ver AcessoSuporte). */
    public function acessarCliente(Request $request, Orgao $orgao): RedirectResponse
    {
        if (in_array($orgao->situacao, \App\Support\OrgaoAtual::SITUACOES_SEM_ACESSO, true)) {
            return redirect()->to(route('plataforma').'#clientes')
                ->with('status', 'O acesso de '.($orgao->nome_curto ?: $orgao->nome).' está suspenso ou encerrado: o sistema dele não abre.');
        }
        \App\Support\AcessoSuporte::iniciar($request, $request->user(), $orgao);

        return redirect()->route('inicio');
    }

    /** "Voltar ao painel da plataforma", na faixa do sistema do cliente: encerra o acesso. */
    public function sairDoCliente(Request $request): RedirectResponse
    {
        $orgaoId = \App\Support\AcessoSuporte::encerrar($request, $request->user());
        $nome = $orgaoId ? Orgao::query()->whereKey($orgaoId)->value('sigla') : null;

        return redirect()->to(route('plataforma').'#clientes')
            ->with('status', $nome ? "Acesso ao sistema de {$nome} encerrado." : 'Nenhum acesso a sistema de cliente estava aberto.');
    }

    public function medir(Request $request, Orgao $orgao): RedirectResponse
    {
        $m = $this->preservacao->medir($orgao, $request->user()->id, $request->ip());

        return redirect()->route('plataforma.cliente', [$orgao, 'aba' => 'preservacao'])
            ->with('status', 'Medição feita: '.$m->arquivos.' arquivo(s), '.number_format($m->bytes / 1048576, 1, ',', '.').' MB.');
    }

    public function integridade(Request $request, Orgao $orgao): RedirectResponse
    {
        $v = $this->preservacao->verificarIntegridade($orgao, 50, $request->user()->id, $request->ip());

        return redirect()->route('plataforma.cliente', [$orgao, 'aba' => 'preservacao'])
            ->with('status', 'Verificação feita: '.$v->conferidos.' conferido(s), '.$v->falhas.' com hash diferente, '.$v->ausentes.' ausente(s).');
    }

    public function devolucao(Request $request, Orgao $orgao): RedirectResponse
    {
        $dados = $request->validate(['devolvido_em' => ['required', 'date', 'before_or_equal:today']]);

        return $this->feito(fn () => $this->clientes->registrarDevolucao($orgao, $dados['devolvido_em'], $request->user()),
            $orgao, 'encerramento', 'Devolução registrada. Prazo para eliminar os dados no Acervium definido.');
    }

    private function regrasCadastro(?Orgao $orgao): array
    {
        // Endereço próprio do cliente: minúsculas, sem "https://" nem barra, antes de validar e de comparar.
        // Só quando o campo vem no formulário: sem ele, o endereço já salvo não pode virar null.
        if (request()->has('endereco_acesso')) {
            request()->merge(['endereco_acesso' => \App\Support\ClienteDoEndereco::normalizar(request()->input('endereco_acesso'))]);
        }

        return [
            'nome' => ['required', 'string', 'max:180'],
            'nome_curto' => ['nullable', 'string', 'max:80'],
            'sigla' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9-]+$/', Rule::unique('orgaos', 'sigla')->ignore($orgao?->id)],
            'tipo' => ['required', Rule::in(Orgao::TIPOS)],
            'cnpj' => ['nullable', 'string', 'max:18', 'regex:/^[0-9.\/-]+$/'],
            'uf' => ['required', 'string', 'size:2', 'alpha'],
            'municipio' => ['nullable', 'string', 'max:120'],
            'codigo_ibge' => ['nullable', 'digits:7'],
            'endereco_acesso' => ['nullable', 'string', 'max:120', 'regex:/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/',
                Rule::unique('orgaos', 'endereco_acesso')->ignore($orgao?->id),
                function (string $atributo, mixed $valor, \Closure $falha): void {
                    if (\App\Support\ClienteDoEndereco::ehPrincipal((string) $valor)) {
                        $falha('Esse é o endereço principal do Acervium. Use um endereço próprio do cliente, ex.: rosario.'.\App\Support\ClienteDoEndereco::dominioPrincipal().'.');
                    }
                }],
            'caixas_estimadas' => ['nullable', 'integer', 'min:0'],
            'metros_lineares' => ['nullable', 'numeric', 'min:0'],
            'paginas_estimadas' => ['nullable', 'integer', 'min:0'],
        ];
    }

    private function feito(callable $acao, Orgao $orgao, string $aba, string $mensagem): RedirectResponse
    {
        try {
            $acao();
        } catch (RegraArquivistica $e) {
            return redirect()->route('plataforma.cliente', [$orgao, 'aba' => $aba])->withErrors(['regra' => $e->getMessage()])->withInput();
        }

        return redirect()->route('plataforma.cliente', [$orgao, 'aba' => $aba])->with('status', $mensagem);
    }
}
