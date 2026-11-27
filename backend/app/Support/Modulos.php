<?php

namespace App\Support;

use App\Models\Orgao;

/**
 * Módulos que o plano do cliente liga e desliga. Efetivo = módulos do plano do contrato vigente, com as exceções
 * gravadas no cliente (orgaos.modulos) por cima. Cliente sem contrato vigente fica só com o básico (o acervo).
 * Desligar um módulo esconde a tela e bloqueia a API (middleware "modulo:<codigo>").
 */
class Modulos
{
    public const CATALOGO = [
        'portal_lai' => 'Pedidos LAI e portal da transparência',
        'estacao' => 'Estação de escaneamento sem internet',
        'campo' => 'Leitura de caixa pelo celular',
        'exportacao' => 'Exportação e devolução do acervo (BagIt)',
        'ocr_ia' => 'OCR com IA (PaddleOCR-VL)',
        'classificacao_ia' => 'Classificação por IA',
        'assistente' => 'Assistente de IA',
    ];

    private const ATRIBUTO = 'acervium.modulos';

    /** @return array<string, bool> */
    public static function efetivos(Orgao|int $orgao): array
    {
        $id = $orgao instanceof Orgao ? $orgao->id : $orgao;
        // Cache só na requisição HTTP em andamento; fora dela (fila, agendador, testes), calcula de novo.
        $saco = ! app()->runningInConsole() && app()->bound('request') ? request()->attributes : null;
        $cache = $saco?->get(self::ATRIBUTO, []) ?? [];
        if (! isset($cache[$id])) {
            $orgao = $orgao instanceof Orgao ? $orgao : Orgao::query()->find($id);
            $doPlano = $orgao?->contratoVigente()?->plano?->modulos ?? [];
            $base = array_fill_keys(array_keys(self::CATALOGO), false);
            foreach ($doPlano as $m) {
                if (array_key_exists($m, $base)) {
                    $base[$m] = true;
                }
            }
            foreach ((array) ($orgao?->modulos ?? []) as $m => $ligado) {
                if (array_key_exists($m, $base)) {
                    $base[$m] = (bool) $ligado;
                }
            }
            $cache[$id] = $base;
            $saco?->set(self::ATRIBUTO, $cache);
        }

        return $cache[$id];
    }

    public static function ativo(Orgao|int|null $orgao, string $modulo): bool
    {
        return $orgao !== null && (self::efetivos($orgao)[$modulo] ?? false);
    }

    /** Depois de mudar plano, contrato ou exceções. */
    public static function esquecer(): void
    {
        if (app()->bound('request')) {
            request()->attributes->remove(self::ATRIBUTO);
        }
    }
}
