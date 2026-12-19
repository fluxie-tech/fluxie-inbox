<?php

namespace App\Services\Bot\Nodes;

use App\Services\Bot\BotMessages;
use App\Services\Bot\BotRun;
use App\Services\Bot\ChoiceReply;
use App\Services\Bot\Flow\NodeData;
use App\Services\Bot\Step;

use function array_column;
use function implode;
use function is_int;
use function trim;

/**
 * Menu numerado: mostra as opções, espera um número e repete o aviso até duas vezes antes de mandar o cliente à fila.
 * As opções mostradas ficam na sessão (`_choices`), para o número valer para a lista que o cliente viu.
 */
abstract class ChoiceNode extends Node
{
    public const MAX_ATTEMPTS = 3;

    /** @return array<int, array{label: string, value: int}> */
    abstract protected function choices(BotRun $run, NodeData $data): array;

    abstract protected function picked(BotRun $run, NodeData $data, int $value): Step;

    public function enter(BotRun $run, NodeData $data): Step
    {
        $choices = $this->choices($run, $data);

        if ($choices === []) {
            return Step::leave('erros');
        }

        $menu = $this->render($run, $data, $choices);

        $run->set('_choices', array_column($choices, 'value'));
        $run->set('_menu', $menu);
        $run->say($menu);

        return Step::wait('menu', $data->int('timeout_min', 10));
    }

    public function answer(BotRun $run, NodeData $data, string $text): Step
    {
        $number = ChoiceReply::number($text);
        $picked = $number === null ? null : data_get($run->session->vars, ['_choices', $number - 1]);

        if (is_int($picked)) {
            return $this->picked($run, $data, $picked);
        }

        $run->session->attempts++;

        if ($run->session->attempts >= self::MAX_ATTEMPTS) {
            return Step::leave('erros');
        }

        $run->say($data->filled('invalido') ? $data->string('invalido') : BotMessages::text($run->flow, 'opcao_invalida'));
        $run->say($run->text('_menu'));

        return Step::wait('menu', $data->int('timeout_min', 10));
    }

    /** @param  array<int, array{label: string, value: int}>  $choices */
    private function render(BotRun $run, NodeData $data, array $choices): string
    {
        $lines = [];
        foreach ($choices as $i => $choice) {
            $lines[] = ($i + 1).' - '.$choice['label'];
        }

        $footer = BotMessages::text($run->flow, 'rodape_sair');

        return trim($data->string('texto'))."\n\n".implode("\n", $lines).($footer === '' ? '' : "\n\n".$footer);
    }
}
