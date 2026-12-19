<?php

namespace App\Services\Bot\Flow;

use App\Services\Bot\Nodes\EsperarNode;

use function array_filter;
use function array_flip;
use function array_intersect_key;
use function max;

/** As esperas de uma execução do bot (da resposta do cliente até a próxima pergunta) dormem num job só, de 120 s de timeout. */
final class WaitBudget
{
    /**
     * A maior soma de Esperar num caminho entre duas esperas do cliente não pode passar do teto. Só para grafo sem laço sem
     * espera, que o `FlowValidator` recusa antes.
     *
     * @param  list<string>  $order  os blocos alcançáveis que não esperam o cliente, do fim para o começo
     * @return list<string>
     */
    public static function check(FlowGraph $flow, array $order): array
    {
        $sums = [];

        foreach ($order as $id) {
            $sums[$id] = ($flow->type($id) === NodeType::Esperar ? EsperarNode::seconds($flow->data($id)) : 0)
                + max([0, ...array_intersect_key($sums, array_flip($flow->successors($id)))]);
        }

        $over = array_filter($sums, fn (int $sum): bool => $sum > EsperarNode::MAX_TOTAL_SECONDS);

        return $over === []
            ? []
            : ['Os blocos Esperar somam '.max($over).' s sem uma pergunta ao cliente no meio; o máximo é '.EsperarNode::MAX_TOTAL_SECONDS.' s.'];
    }
}
