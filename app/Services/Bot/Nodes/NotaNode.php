<?php

namespace App\Services\Bot\Nodes;

use App\Services\Bot\BotRun;
use App\Services\Bot\Flow\NodeData;
use App\Services\Bot\Step;
use App\Services\Bot\Vars;
use Illuminate\Support\Str;

use function trim;

/** Registra uma nota interna (só a equipe vê) com o que o bot coletou; variável que não existe vira vazio. */
final class NotaNode extends Node
{
    public function enter(BotRun $run, NodeData $data): Step
    {
        // O `Vars` deixa `{{x}}` literal quando não conhece `x` (serve ao cliente); na nota da equipe o desconhecido some.
        $body = trim(Str::of(Vars::render($data->string('texto'), $run->vars()))->replaceMatches('/\{\{\s*\w+\s*\}\}/u', '')->toString());

        if ($body !== '') {
            $run->fx->note($body);
        }

        return Step::next();
    }
}
