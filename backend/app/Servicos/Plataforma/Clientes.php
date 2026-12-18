<?php

namespace App\Servicos\Plataforma;

use App\Exceptions\RegraArquivistica;
use App\Models\AditivoContrato;
use App\Models\Auditoria;
use App\Models\ConfiguracaoOrgao;
use App\Models\ContatoCliente;
use App\Models\Contrato;
use App\Models\DocumentoImplantacao;
use App\Models\EtapaImplantacao;
use App\Models\LocalArmazenamento;
use App\Models\Orgao;
use App\Models\PacoteExportacao;
use App\Models\User;
use App\Support\Modulos;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Cadastro e manutenção dos clientes pela equipe da plataforma. Toda mudança vai para a trilha de auditoria
 * DO CLIENTE (o cliente vê o que a plataforma mudou no contrato, nos módulos e na implantação).
 * Nada é apagado: contrato encerra, cliente encerra, e a devolução fica registrada.
 */
class Clientes
{
    /** Dias, depois da devolução do acervo, até a eliminação dos dados no Acervium (contrato de operador LGPD). */
    public const DIAS_ATE_ELIMINAR = 90;

    public function cadastrar(array $dados, User $plataforma): Orgao
    {
        return DB::transaction(function () use ($dados, $plataforma) {
            if (Orgao::query()->where('sigla', mb_strtoupper(trim((string) $dados['sigla'])))->exists()) {
                throw new RegraArquivistica('Já existe cliente com a sigla '.$dados['sigla'].'.');
            }
            $orgao = Orgao::query()->create($this->camposCadastro($dados) + ['situacao' => 'implantacao']);
            ConfiguracaoOrgao::paraOrgao($orgao);
            $ordem = 0;
            foreach (EtapaImplantacao::PADRAO as $codigo => $nome) {
                EtapaImplantacao::query()->create(['orgao_id' => $orgao->id, 'ordem' => ++$ordem, 'codigo' => $codigo, 'nome' => $nome]);
            }
            $this->auditar($plataforma, $orgao, 'plataforma.cliente_criado', ['sigla' => $orgao->sigla]);

            return $orgao;
        });
    }

    public function atualizarCadastro(Orgao $orgao, array $dados, User $plataforma): Orgao
    {
        if (isset($dados['situacao']) && ! array_key_exists($dados['situacao'], Orgao::SITUACOES)) {
            throw new RegraArquivistica('Situação inválida.');
        }
        $campos = $this->camposCadastro($dados) + (isset($dados['situacao']) ? ['situacao' => $dados['situacao']] : []);
        if (isset($campos['sigla']) && Orgao::query()->where('sigla', $campos['sigla'])->whereKeyNot($orgao->id)->exists()) {
            throw new RegraArquivistica('Já existe cliente com a sigla '.$campos['sigla'].'.');
        }
        $orgao->fill($campos);
        $mudou = array_keys($orgao->getDirty());
        $orgao->save();
        $this->auditar($plataforma, $orgao, 'plataforma.cliente_alterado', ['campos' => $mudou]);

        return $orgao;
    }

    public function salvarContrato(Orgao $orgao, array $dados, User $plataforma, ?Contrato $contrato = null): Contrato
    {
        if (Carbon::parse($dados['fim'])->lt(Carbon::parse($dados['inicio']))) {
            throw new RegraArquivistica('O fim do contrato não pode ser antes do início.');
        }
        if (! array_key_exists($dados['forma_cobranca'], Contrato::FORMAS_COBRANCA)) {
            throw new RegraArquivistica('Forma de cobrança inválida.');
        }
        $contrato = DB::transaction(function () use ($orgao, $dados, $contrato) {
            if (($dados['situacao'] ?? 'vigente') === 'vigente') {
                // Um contrato vigente por cliente: o anterior é encerrado, não apagado.
                Contrato::query()->where('orgao_id', $orgao->id)->where('situacao', 'vigente')
                    ->when($contrato, fn ($q) => $q->whereKeyNot($contrato->id))->update(['situacao' => 'encerrado']);
            }
            $campos = array_intersect_key($dados, array_flip(['plano_id', 'numero', 'processo_licitatorio', 'modalidade', 'inicio', 'fim', 'forma_cobranca',
                'valor_pagina', 'valor_mensal', 'franquia_paginas_mes', 'armazenamento_gb', 'usuarios', 'estacoes', 'situacao', 'observacoes']));
            if ($contrato) {
                $contrato->update($campos);

                return $contrato;
            }

            return Contrato::query()->create($campos + ['orgao_id' => $orgao->id]);
        });
        Modulos::esquecer();
        $this->auditar($plataforma, $orgao, 'plataforma.contrato', ['contrato' => $contrato->numero, 'plano' => $contrato->plano?->codigo, 'fim' => $contrato->fim->toDateString()]);

        return $contrato;
    }

    public function aditivo(Contrato $contrato, array $dados, User $plataforma): AditivoContrato
    {
        if (! empty($dados['nova_data_fim']) && Carbon::parse($dados['nova_data_fim'])->lte($contrato->fimVigente())) {
            throw new RegraArquivistica('A prorrogação precisa levar o fim para depois de '.$contrato->fimVigente()->format('d/m/Y').'.');
        }
        $aditivo = AditivoContrato::query()->create(['contrato_id' => $contrato->id] + array_intersect_key($dados, array_flip(['numero', 'objeto', 'nova_data_fim', 'assinado_em'])));
        Modulos::esquecer();
        $this->auditar($plataforma, $contrato->orgao, 'plataforma.contrato', ['aditivo' => $aditivo->numero, 'nova_data_fim' => $aditivo->nova_data_fim?->toDateString()]);

        return $aditivo;
    }

    /**
     * Exceções ao plano por cliente.
     *
     * @param  array<string, bool|null>  $excecoes  true liga, false desliga, null segue o plano
     * @return array<string, bool> módulos efetivos
     */
    public function modulos(Orgao $orgao, array $excecoes, User $plataforma): array
    {
        $valido = array_intersect_key($excecoes, Modulos::CATALOGO);
        $orgao->update(['modulos' => array_filter($valido, fn ($v) => $v !== null) ?: null]);
        Modulos::esquecer();
        $efetivos = Modulos::efetivos($orgao->refresh());
        $this->auditar($plataforma, $orgao, 'plataforma.modulos', ['ligados' => array_keys(array_filter($efetivos))]);

        return $efetivos;
    }

    public function contato(Orgao $orgao, string $papel, array $dados, User $plataforma): ContatoCliente
    {
        if (! array_key_exists($papel, ContatoCliente::PAPEIS)) {
            throw new RegraArquivistica('Papel de contato inválido.');
        }
        $c = ContatoCliente::query()->updateOrCreate(['orgao_id' => $orgao->id, 'papel' => $papel], array_intersect_key($dados, array_flip(['nome', 'email', 'telefone'])));
        $this->auditar($plataforma, $orgao, 'plataforma.cliente_alterado', ['contato' => $papel]);

        return $c;
    }

    public function etapa(EtapaImplantacao $etapa, array $dados, User $plataforma): EtapaImplantacao
    {
        $etapa->update(array_intersect_key($dados, array_flip(['previsto_em', 'realizado_em', 'responsavel', 'observacao'])));
        $orgao = Orgao::query()->findOrFail($etapa->orgao_id);
        // Implantação concluída (todas as etapas realizadas): o cliente passa a "ativo".
        if ($orgao->situacao === 'implantacao' && $orgao->etapas()->whereNull('realizado_em')->doesntExist()) {
            $orgao->update(['situacao' => 'ativo']);
        }
        $this->auditar($plataforma, $orgao, 'plataforma.implantacao', ['etapa' => $etapa->codigo, 'realizado_em' => $etapa->realizado_em?->toDateString()]);

        return $etapa;
    }

    public function documentoImplantacao(Orgao $orgao, array $dados, User $plataforma): DocumentoImplantacao
    {
        if (! array_key_exists($dados['tipo'] ?? '', DocumentoImplantacao::TIPOS)) {
            throw new RegraArquivistica('Tipo de documento inválido.');
        }
        $d = DocumentoImplantacao::query()->create(['orgao_id' => $orgao->id] + array_intersect_key($dados, array_flip(['tipo', 'descricao', 'numero', 'data'])));
        $this->auditar($plataforma, $orgao, 'plataforma.implantacao', ['documento' => $d->tipo]);

        return $d;
    }

    public function local(Orgao $orgao, string $papel, array $dados, User $plataforma): LocalArmazenamento
    {
        if (! array_key_exists($papel, LocalArmazenamento::PAPEIS)) {
            throw new RegraArquivistica('Papel do local inválido.');
        }
        if (isset($dados['situacao']) && ! array_key_exists($dados['situacao'], LocalArmazenamento::SITUACOES)) {
            throw new RegraArquivistica('Situação do local inválida.');
        }
        $l = LocalArmazenamento::query()->updateOrCreate(['orgao_id' => $orgao->id, 'papel' => $papel], array_intersect_key($dados, array_flip([
            'provedor', 'regiao', 'endereco', 'bloqueio_exclusao', 'capacidade_gb', 'situacao', 'ultimo_backup_em', 'ultimo_teste_restauracao_em'])));
        $this->auditar($plataforma, $orgao, 'plataforma.preservacao', ['local' => $papel, 'situacao' => $l->situacao]);

        return $l;
    }

    /** Registra a devolução do acervo e o prazo para eliminar os dados no Acervium. Não apaga nada agora. */
    public function registrarDevolucao(Orgao $orgao, string $devolvidoEm, User $plataforma): Orgao
    {
        $data = Carbon::parse($devolvidoEm)->startOfDay();
        if (! PacoteExportacao::query()->where('orgao_id', $orgao->id)->where('finalidade', 'devolucao')->exists()) {
            throw new RegraArquivistica('Gere o pacote de devolução (Gestão › Exportação) antes de registrar a devolução.');
        }
        $orgao->update(['situacao' => 'encerramento', 'devolvido_em' => $data, 'eliminar_dados_ate' => $data->copy()->addDays(self::DIAS_ATE_ELIMINAR)]);
        $this->auditar($plataforma, $orgao, 'plataforma.encerramento', ['devolvido_em' => $data->toDateString(), 'eliminar_dados_ate' => $orgao->eliminar_dados_ate->toDateString()]);

        return $orgao;
    }

    private function camposCadastro(array $dados): array
    {
        $campos = array_intersect_key($dados, array_flip(['nome', 'nome_curto', 'sigla', 'tipo', 'cnpj', 'uf', 'municipio', 'codigo_ibge', 'endereco_acesso',
            'caixas_estimadas', 'metros_lineares', 'paginas_estimadas']));
        if (isset($campos['tipo']) && ! in_array($campos['tipo'], Orgao::TIPOS, true)) {
            throw new RegraArquivistica('Tipo de órgão inválido.');
        }
        if (isset($campos['sigla'])) {
            $campos['sigla'] = mb_strtoupper(trim($campos['sigla']));
        }
        if (isset($campos['uf'])) {
            $campos['uf'] = mb_strtoupper(trim($campos['uf']));
        }
        if (array_key_exists('endereco_acesso', $campos)) {
            // Vazio vira null: o índice único aceita vários clientes sem endereço próprio.
            $campos['endereco_acesso'] = \App\Support\ClienteDoEndereco::normalizar($campos['endereco_acesso']);
        }

        return $campos;
    }

    private function auditar(User $plataforma, Orgao $orgao, string $acao, array $detalhes): void
    {
        Auditoria::registrar($plataforma->id, $acao, 'orgao:'.$orgao->sigla, $detalhes + ['por' => 'plataforma'], request()?->ip(), orgaoId: $orgao->id);
    }
}
