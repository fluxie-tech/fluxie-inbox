<?php

namespace Tests\Concerns;

use App\Enums\MessageOrigin;
use App\Models\Message;
use App\Models\WorkflowVersion;

use function array_map;

/** Monta grafos de fluxo do bot a partir de listas curtas e lê o que o bot respondeu. */
trait BuildsBotFlows
{
    /**
     * @param  list<array{string, string, array<string, mixed>}>  $nodes  [id, tipo, dados]
     * @param  list<array{string, string, string}>  $edges  [de, porta, para]
     * @return array<string, mixed>
     */
    private function graph(array $nodes, array $edges): array
    {
        return [
            'nodes' => array_map(fn (array $n): array => ['id' => $n[0], 'type' => $n[1], 'x' => 0, 'y' => 0, 'data' => $n[2]], $nodes),
            'edges' => array_map(fn (array $e): array => ['from' => $e[0], 'port' => $e[1], 'to' => $e[2]], $edges),
        ];
    }

    /**
     * @param  list<array{string, string, array<string, mixed>}>  $nodes
     * @param  list<array{string, string, string}>  $edges
     */
    private function version(array $nodes, array $edges): WorkflowVersion
    {
        return WorkflowVersion::factory()->create(['graph' => $this->graph($nodes, $edges)]);
    }

    /** @return list<string> */
    private function botTexts(): array
    {
        return Message::query()->where('ticket_id', $this->ticket->id)->where('origin', MessageOrigin::BOT->value)->orderBy('id')->pluck('body')->all();
    }
}
