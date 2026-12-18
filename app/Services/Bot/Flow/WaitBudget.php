<?php

namespace App\Services\Bot\Flow;

use App\Services\Bot\Nodes\EsperarNode;

use function array_map;
use function max;

/** As esperas de uma execução do bot (da resposta do cliente até a próxima pergunta) dormem num job só, de 120 s de timeout. */
final class WaitBudget
{
    /**
     * A maior soma de Esperar num caminho entre duas esperas do cliente não pode passar do teto. Só para grafo sem laço sem
     * espera, que o `FlowValidator` recusa antes.
     *
     * @param  list<string>  $ids  os blocos alcançáveis
     * @return list<string>
     */
    public static function check(FlowGraph $flow, array $ids): array
    {
        $memo = [];

        $from = function (string $id) use (&$from, &$memo, $flow): int {
            $type = $flow->type($id);

            if ($type === null || $type->waits()) {
                return 0;
            }

            return $memo[$id] ??= ($type === NodeType::Esperar ? EsperarNode::seconds($flow->data($id)) : 0)
                + max([0, ...array_map($from, $flow->successors($id))]);
        };

        $longest = max([0, ...array_map($from, $ids)]);

        return $longest > EsperarNode::MAX_TOTAL_SECONDS
            ? ["Os blocos Esperar somam {$longest} s sem uma pergunta ao cliente no meio; o máximo é ".EsperarNode::MAX_TOTAL_SECONDS.' s.']
            : [];
    }
}
