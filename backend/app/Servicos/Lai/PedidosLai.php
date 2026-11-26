<?php

namespace App\Servicos\Lai;

use App\Exceptions\RegraArquivistica;
use App\Models\Auditoria;
use App\Models\Dossie;
use App\Models\PedidoLai;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Pedidos de acesso à informação (LAI, art. 11; seção 9.8): 20 dias corridos a partir do recebimento,
 * prorrogáveis UMA vez por mais 10 com justificativa. Negativa exige fundamento. Tudo na auditoria.
 */
class PedidosLai
{
    public function registrar(int $orgaoId, User $usuario, string $solicitante, string $descricao, ?string $recebidoEm = null, ?string $protocolo = null): PedidoLai
    {
        if (mb_strlen(trim($solicitante)) < 3 || mb_strlen(trim($descricao)) < 10) {
            throw new RegraArquivistica('Informe o solicitante e descreva o pedido (pelo menos 10 caracteres).');
        }
        $recebido = $recebidoEm ? Carbon::parse($recebidoEm)->startOfDay() : Carbon::today();
        if ($recebido->gt(Carbon::today())) {
            throw new RegraArquivistica('A data de recebimento não pode ser futura.');
        }

        return DB::transaction(function () use ($orgaoId, $usuario, $solicitante, $descricao, $recebido, $protocolo) {
            $protocolo = $protocolo ? trim($protocolo) : $this->proximoProtocolo($orgaoId, (int) $recebido->year);
            if (PedidoLai::query()->where('orgao_id', $orgaoId)->where('protocolo', $protocolo)->exists()) {
                throw new RegraArquivistica('Já existe pedido com o protocolo '.$protocolo.'.');
            }
            $pedido = PedidoLai::query()->create([
                'orgao_id' => $orgaoId, 'protocolo' => $protocolo, 'solicitante' => mb_substr(trim($solicitante), 0, 180),
                'descricao' => trim($descricao), 'recebido_em' => $recebido, 'prazo_em' => $recebido->copy()->addDays(PedidoLai::PRAZO_DIAS),
                'situacao' => 'aberto', 'registrado_por' => $usuario->id,
            ]);
            Auditoria::registrar($usuario->id, 'lai.pedido', 'lai:'.$protocolo, ['prazo' => $pedido->prazo_em->toDateString()]);

            return $pedido;
        });
    }

    public function prorrogar(PedidoLai $pedido, User $usuario, string $motivo): PedidoLai
    {
        if (! $pedido->aberto()) {
            throw new RegraArquivistica('Só pedido aberto pode ser prorrogado.');
        }
        if ($pedido->prorrogado) {
            throw new RegraArquivistica('O prazo da LAI só pode ser prorrogado uma vez (art. 11, § 2º).');
        }
        if (mb_strlen(trim($motivo)) < 10) {
            throw new RegraArquivistica('A prorrogação exige justificativa expressa (pelo menos 10 caracteres).');
        }
        if ($pedido->diasRestantes() < 0) {
            throw new RegraArquivistica('O prazo já venceu: não cabe mais prorrogação.');
        }
        $pedido->update([
            'prorrogado' => true, 'motivo_prorrogacao' => mb_substr(trim($motivo), 0, 255),
            'prazo_em' => $pedido->prazo_em->copy()->addDays(PedidoLai::PRORROGACAO_DIAS),
        ]);
        Auditoria::registrar($usuario->id, 'lai.prorrogado', 'lai:'.$pedido->protocolo, ['novo_prazo' => $pedido->prazo_em->toDateString(), 'motivo' => trim($motivo)]);

        return $pedido;
    }

    public function responder(PedidoLai $pedido, User $usuario, string $situacao, string $resposta, ?Dossie $dossie = null): PedidoLai
    {
        if (! $pedido->aberto()) {
            throw new RegraArquivistica('Este pedido já foi respondido.');
        }
        if (! in_array($situacao, ['respondido', 'negado', 'parcial'], true)) {
            throw new RegraArquivistica('Situação inválida: use respondido, negado ou parcial.');
        }
        $minimo = $situacao === 'respondido' ? 5 : 30;
        if (mb_strlen(trim($resposta)) < $minimo) {
            throw new RegraArquivistica($situacao === 'respondido' ? 'Escreva a resposta.' : 'Negativa ou acesso parcial exige fundamentação (pelo menos 30 caracteres, citando a base legal).');
        }
        $pedido->update(['situacao' => $situacao, 'resposta' => trim($resposta), 'respondido_em' => Carbon::now(), 'dossie_id' => $dossie?->id]);
        Auditoria::registrar($usuario->id, 'lai.respondido', 'lai:'.$pedido->protocolo, [
            'situacao' => $situacao, 'no_prazo' => $pedido->diasRestantes() >= 0, 'dossie' => $dossie?->codigo,
        ]);

        return $pedido;
    }

    private function proximoProtocolo(int $orgaoId, int $ano): string
    {
        $n = PedidoLai::query()->where('orgao_id', $orgaoId)->where('protocolo', 'like', 'LAI-'.$ano.'-%')->count() + 1;

        return sprintf('LAI-%d-%04d', $ano, $n);
    }
}
