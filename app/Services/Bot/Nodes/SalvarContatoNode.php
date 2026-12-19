<?php

namespace App\Services\Bot\Nodes;

use App\Services\Bot\BotRun;
use App\Services\Bot\Flow\NodeData;
use App\Services\Bot\Step;

use function in_array;
use function trim;

/** Grava uma variável num campo do contato (só nome, e-mail e empresa) e deixa o contato elegível ao envio ao Google. */
final class SalvarContatoNode extends Node
{
    public const FIELDS = ['name', 'email', 'company'];

    public function enter(BotRun $run, NodeData $data): Step
    {
        $field = $data->string('campo');
        $value = $run->text($data->string('variavel'));

        if (in_array($field, self::FIELDS, true) && trim($value) !== '') {
            $run->fx->saveContactField($field, $value);
        }

        return Step::next();
    }
}
