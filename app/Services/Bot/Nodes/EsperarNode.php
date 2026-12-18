<?php

namespace App\Services\Bot\Nodes;

use App\Services\Bot\BotRun;
use App\Services\Bot\Flow\NodeData;
use App\Services\Bot\Step;

use function max;
use function min;

/** Pausa de 1 a 30 s mostrando "digitando…" ao cliente. */
final class EsperarNode extends Node
{
    public const MIN_SECONDS = 1;

    public const MAX_SECONDS = 30;

    /** Soma das esperas de uma execução (da resposta do cliente até a próxima pergunta): tudo dorme num job de 120 s de timeout. */
    public const MAX_TOTAL_SECONDS = 60;

    public function enter(BotRun $run, NodeData $data): Step
    {
        $run->fx->wait(self::seconds($data));

        return Step::next();
    }

    public static function seconds(NodeData $data): int
    {
        return max(self::MIN_SECONDS, min(self::MAX_SECONDS, $data->int('segundos', self::MIN_SECONDS)));
    }
}
