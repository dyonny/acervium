<?php

namespace App\Servicos\Assistente;

use App\Exceptions\RegraArquivistica;
use App\Models\AcaoProposta;
use App\Models\Auditoria;
use App\Models\ConfiguracaoOrgao;
use App\Models\Dossie;
use App\Models\User;
use App\Servicos\Custodia\LegalHold;
use App\Servicos\Eliminacao;
use App\Support\Acesso;
use App\Support\Soberania;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Assistente de IA que executa tarefas SÓ com aprovação de servidor (seção 13, item 14).
 *
 * 1. propor(): exige o módulo "assistente" ligado no órgão. Monta o contexto só com metadados de dossiês que o
 *    usuário pode ver E que podem sair do servidor (sigilosos e saúde nunca vão; Soberania). O provedor devolve
 *    propostas; cada uma é validada (ação da lista fechada, alvo dentro do contexto) e gravada como pendente.
 * 2. decidir(): uma gestora ou admin, que possa gerir o dossiê, aprova ou recusa. Só na aprovação a ação roda,
 *    pelos mesmos serviços e regras da tela (congelar, liberar, incluir na listagem da CPAD).
 */
class Assistente
{
    /** Ações que o assistente pode propor. Nada de apagar, certificar ou mudar permissão. */
    public const ACOES = [
        'congelar' => 'Congelar dossiê (legal hold)',
        'liberar_congelamento' => 'Liberar congelamento',
        'incluir_listagem_eliminacao' => 'Incluir na listagem de eliminação para a CPAD',
    ];

    public function __construct(private ProvedorAssistente $provedor, private LegalHold $legalHold, private Eliminacao $eliminacao)
    {
    }

    /** @return list<AcaoProposta> */
    public function propor(User $usuario, string $pedido): array
    {
        $orgaoId = \App\Support\OrgaoAtual::exigir($usuario);
        $config = ConfiguracaoOrgao::paraOrgao($orgaoId);
        if (! \App\Support\Modulos::ativo($orgaoId, 'assistente')) {
            throw new RegraArquivistica('O plano contratado não inclui o assistente de IA.');
        }
        if (! (($config->modulos_ia ?? [])['assistente'] ?? false)) {
            throw new RegraArquivistica('O assistente de IA está desligado neste órgão.');
        }
        $pedido = trim($pedido);
        if (mb_strlen($pedido) < 5 || mb_strlen($pedido) > 1000) {
            throw new RegraArquivistica('Escreva o pedido ao assistente (5 a 1.000 caracteres).');
        }

        $dossies = Acesso::aplicarDossies(Dossie::query()->with('classe:id,codigo,nome'), $usuario)->where('orgao_id', $orgaoId)->limit(500)->get()
            ->filter(fn (Dossie $d) => Soberania::podeSair($d, $config));
        $contexto = $dossies->map(fn (Dossie $d) => [
            'codigo' => $d->codigo, 'assunto' => $d->assunto, 'classe' => $d->classe?->codigo, 'ano' => $d->ano, 'sigilo' => $d->sigilo, 'legal_hold' => $d->legal_hold,
        ])->values()->all();
        $permitidos = $dossies->pluck('codigo')->all();

        $propostas = [];
        foreach ($this->provedor->propor($pedido, $contexto) as $p) {
            $acao = (string) ($p['acao'] ?? '');
            $alvo = (string) ($p['alvo'] ?? '');
            if (! array_key_exists($acao, self::ACOES) || ! in_array($alvo, $permitidos, true)) {
                Auditoria::registrar($usuario->id, 'assistente.proposta', 'dossie:'.mb_substr($alvo, 0, 40), ['descartada' => true, 'acao' => mb_substr($acao, 0, 40)]);

                continue; // proposta fora da lista ou de dossiê fora do contexto: descartada
            }
            $proposta = AcaoProposta::query()->create([
                'orgao_id' => $orgaoId, 'acao' => $acao, 'alvo' => $alvo,
                'parametros' => array_intersect_key((array) ($p['parametros'] ?? []), array_flip(['motivo', 'referencia'])),
                'justificativa' => mb_substr(trim((string) ($p['justificativa'] ?? '')), 0, 500) ?: 'Sem justificativa.',
                'origem' => $this->provedor->nome(), 'solicitada_por' => $usuario->id,
            ]);
            Auditoria::registrar($usuario->id, 'assistente.proposta', 'dossie:'.$alvo, ['proposta' => $proposta->id, 'acao' => $acao, 'provedor' => $this->provedor->nome()]);
            $propostas[] = $proposta;
        }

        return $propostas;
    }

    public function decidir(AcaoProposta $proposta, User $usuario, bool $aprovar, ?string $motivo = null): AcaoProposta
    {
        return DB::transaction(function () use ($proposta, $usuario, $aprovar, $motivo) {
            $proposta = AcaoProposta::query()->lockForUpdate()->findOrFail($proposta->id);
            if ($proposta->situacao !== 'pendente') {
                throw new RegraArquivistica('Esta proposta já foi decidida.');
            }
            if ($aprovar && ! \App\Support\Modulos::ativo($proposta->orgao_id, 'assistente')) {
                throw new RegraArquivistica('O plano contratado não inclui mais o assistente de IA; a proposta não pode ser executada.');
            }
            $dossie = Dossie::query()->where('orgao_id', $proposta->orgao_id)->where('codigo', $proposta->alvo)->first();
            if (! $dossie || Gate::forUser($usuario)->denies('gerir', $dossie)) {
                throw new RegraArquivistica('Você não pode decidir ações sobre este dossiê.');
            }
            if (! $aprovar) {
                $proposta->update(['situacao' => 'recusada', 'decidida_por' => $usuario->id, 'decidida_em' => Carbon::now(), 'resultado' => ['motivo' => $motivo]]);
                Auditoria::registrar($usuario->id, 'assistente.decidida', 'dossie:'.$dossie->codigo, ['proposta' => $proposta->id, 'aprovada' => false]);

                return $proposta;
            }
            $motivoAcao = trim((string) ($proposta->parametros['motivo'] ?? $motivo ?? $proposta->justificativa));
            try {
                $resultado = match ($proposta->acao) {
                    'congelar' => ['congelamento' => $this->legalHold->congelar($dossie, $usuario, $motivoAcao, $proposta->parametros['referencia'] ?? null)->id],
                    'liberar_congelamento' => ['congelamento' => $this->legalHold->liberar($dossie, $usuario, $motivoAcao)->id],
                    'incluir_listagem_eliminacao' => $this->eliminacao->incluirNaListagem($dossie, $usuario),
                };
                $situacao = 'executada';
            } catch (RegraArquivistica $e) {
                $resultado = ['erro' => $e->getMessage()];
                $situacao = 'falhou';
            }
            $proposta->update(['situacao' => $situacao, 'decidida_por' => $usuario->id, 'decidida_em' => Carbon::now(), 'resultado' => $resultado]);
            Auditoria::registrar($usuario->id, 'assistente.decidida', 'dossie:'.$dossie->codigo, ['proposta' => $proposta->id, 'aprovada' => true, 'situacao' => $situacao]);

            return $proposta;
        });
    }
}
