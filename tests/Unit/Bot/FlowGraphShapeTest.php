<?php

namespace Tests\Unit\Bot;

use App\Services\Bot\FlowGraphShape;
use PHPUnit\Framework\TestCase;

use function array_fill;
use function array_map;
use function json_encode;
use function range;
use function str_repeat;
use function strlen;

class FlowGraphShapeTest extends TestCase
{
    private const TOO_BIG = 'A automação passou do tamanho máximo.';

    /** @return array<string, mixed> */
    private function node(string $id = 'i', string $type = 'inicio'): array
    {
        return ['id' => $id, 'type' => $type];
    }

    /** @param  list<array<string, mixed>>  $nodes */
    private function error(array $nodes, mixed $edges = [], mixed $settings = null): ?string
    {
        $graph = ['nodes' => $nodes, 'edges' => $edges];

        if ($settings !== null) {
            $graph['settings'] = $settings;
        }

        return (new FlowGraphShape)->error($graph);
    }

    /** @return list<array<string, mixed>> */
    private function nodes(int $count): array
    {
        return array_map(fn (int $n): array => $this->node("n{$n}"), range(1, $count));
    }

    public function test_grafo_pequeno_cabe_mesmo_sem_a_lista_de_ligacoes(): void
    {
        $this->assertNull((new FlowGraphShape)->error(['nodes' => [$this->node()]]));
        $this->assertNull($this->error([$this->node()], 'texto'));
        $this->assertNull((new FlowGraphShape)->error([]));
    }

    public function test_limite_de_blocos_e_ligacoes(): void
    {
        $this->assertNull($this->error($this->nodes(300)));
        $this->assertSame(self::TOO_BIG, $this->error($this->nodes(301)));

        $this->assertNull($this->error([$this->node()], array_fill(0, 600, [])));
        $this->assertSame(self::TOO_BIG, $this->error([$this->node()], array_fill(0, 601, [])));
    }

    public function test_limite_de_bytes_do_grafo(): void
    {
        $with = fn (int $pad): array => ['nodes' => [$this->node() + ['data' => ['pad' => str_repeat('a', $pad)]]], 'edges' => []];
        $pad = 524288 - strlen((string) json_encode($with(0)));

        $this->assertSame(524288, strlen((string) json_encode($with($pad))));
        $this->assertNull((new FlowGraphShape)->error($with($pad)));
        $this->assertSame(self::TOO_BIG, (new FlowGraphShape)->error($with($pad + 1)));
    }

    public function test_so_blocos_com_id_simples_e_tipo_conhecido(): void
    {
        $unknown = 'A automação tem um bloco de tipo desconhecido.';

        $this->assertNull($this->error([$this->node(str_repeat('a', 40))]));
        $this->assertSame($unknown, $this->error([$this->node(str_repeat('a', 41))]));
        $this->assertSame($unknown, $this->error([['id' => 5, 'type' => 'inicio']]));
        $this->assertSame($unknown, $this->error([['type' => 'inicio']]));
        $this->assertSame($unknown, $this->error([['id' => 'i', 'type' => 5]]));
        $this->assertSame($unknown, $this->error([$this->node('i', 'magia')]));
        $this->assertSame($unknown, $this->error(['texto']));
    }

    public function test_mensagens_da_automacao_conhecidas_em_texto_e_ate_mil_caracteres(): void
    {
        $invalid = 'As mensagens da Automação são inválidas.';

        $this->assertNull($this->error([$this->node()], [], ['mensagens' => ['opcao_invalida' => str_repeat('é', 1000)]]));
        $this->assertSame($invalid, $this->error([$this->node()], [], ['mensagens' => ['opcao_invalida' => str_repeat('é', 1001)]]));
        $this->assertSame($invalid, $this->error([$this->node()], [], ['mensagens' => ['outra' => 'oi']]));
        $this->assertSame($invalid, $this->error([$this->node()], [], ['mensagens' => ['opcao_invalida' => 5]]));
        $this->assertSame($invalid, $this->error([$this->node()], [], 'texto'));
    }
}
