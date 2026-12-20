<?php

namespace Tests\Feature\Services;

use App\Models\Channel;
use App\Services\Waha\WahaClient;
use App\Services\Waha\WahaMessages;
use App\Services\Waha\WahaRequestException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_map;
use function file_get_contents;
use function iterator_to_array;
use function json_decode;
use function range;
use function str_contains;

class WahaMessagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'test-key']);
    }

    private function messages(): WahaMessages
    {
        return new WahaMessages(new WahaClient(Channel::factory()->create(['waha_session' => 'main'])));
    }

    public function test_entrega_o_corpo_de_cada_mensagem_como_veio(): void
    {
        $fixture = json_decode((string) file_get_contents(base_path('tests/Fixtures/waha/chats-all-messages.json')), true);
        Http::fake(['*/api/main/chats/all/messages*' => Http::response($fixture, 200)]);

        $items = iterator_to_array($this->messages()->between(now()->subDay(), now()), false);

        $this->assertSame($fixture, $items);
    }

    public function test_pagina_ate_a_ultima_pagina(): void
    {
        $page = fn (int $n): array => array_map(fn (int $i): array => ['id' => "false_x@c.us_{$i}"], range(1, $n));
        Http::fake(['*/api/main/chats/all/messages*' => Http::sequence()->push($page(100), 200)->push($page(3), 200)]);
        $from = now()->subDay();
        $to = now();

        $this->assertCount(103, iterator_to_array($this->messages()->between($from, $to), false));

        $requests = Http::recorded()->map(fn (array $pair) => $pair[0]->data())->values();
        $this->assertCount(2, $requests);
        $this->assertSame($from->getTimestamp(), (int) $requests[0]['filter.timestamp.gte']);
        $this->assertSame($to->getTimestamp(), (int) $requests[0]['filter.timestamp.lte']);
        $this->assertSame(100, (int) $requests[0]['limit']);
        $this->assertSame(0, (int) $requests[0]['offset']);
        $this->assertSame('false', $requests[0]['downloadMedia']);
        $this->assertSame(100, (int) $requests[1]['offset']);
    }

    public function test_para_no_teto_de_paginas(): void
    {
        $full = array_map(fn (int $i): array => ['id' => "false_x@c.us_{$i}"], range(1, 100));
        Http::fake(['*/api/main/chats/all/messages*' => Http::response($full, 200)]);

        $this->assertCount(200 * 100, iterator_to_array($this->messages()->between(now()->subDay(), now()), false));
        Http::assertSentCount(200);
    }

    public function test_janela_de_varios_dias_vai_em_fatias_de_24h_sem_sobreposicao(): void
    {
        Http::fake(['*/api/main/chats/all/messages*' => Http::response([], 200)]);
        $to = now();
        $from = $to->copy()->subDays(3);

        iterator_to_array($this->messages()->between($from, $to), false);

        $requests = Http::recorded()->map(fn (array $pair) => $pair[0]->data())->values();
        $this->assertCount(3, $requests);
        $end = $to->getTimestamp();
        // Da fatia mais nova para a mais antiga: se um teto parar a leitura, o que sobra é o mais recente.
        $this->assertSame([$end - 86400, $end - 172801, $from->getTimestamp()], $requests->map(fn (array $r): int => (int) $r['filter.timestamp.gte'])->all());
        $this->assertSame([$end, $end - 86401, $end - 172802], $requests->map(fn (array $r): int => (int) $r['filter.timestamp.lte'])->all());
    }

    public function test_fatia_que_bate_o_teto_de_paginas_avisa_no_log(): void
    {
        $full = array_map(fn (int $i): array => ['id' => "false_x@c.us_{$i}"], range(1, 100));
        Http::fake(['*/api/main/chats/all/messages*' => Http::response($full, 200)]);
        Log::spy();
        $from = now()->subDay();
        $to = now();

        iterator_to_array($this->messages()->between($from, $to), false);

        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => str_contains($message, 'teto')
            && $context === ['sessao' => 'main', 'de' => $from->getTimestamp(), 'ate' => $to->getTimestamp()]);
    }

    public function test_falha_do_waha_lanca_waha_request_exception(): void
    {
        Http::fake(['*/api/main/chats/all/messages*' => Http::response(['message' => 'boom'], 500)]);

        $this->expectException(WahaRequestException::class);

        iterator_to_array($this->messages()->between(now()->subDay(), now()), false);
    }

    public function test_janela_de_um_instante_so_pede_uma_vez(): void
    {
        Http::fake(['*/api/main/chats/all/messages*' => Http::response([], 200)]);
        $at = now();

        iterator_to_array($this->messages()->between($at, $at), false);

        Http::assertSentCount(1);
    }

    /** @return array<string, array{string, list<array<mixed>>}> */
    public static function dirtyPages(): array
    {
        return [
            'itens que não são objetos saem' => ['[1,"x",null,{"id":"a"},["l"]]', [['id' => 'a'], []]],
            'chaves numéricas saem do item' => ['[{"id":"a","0":"x"}]', [['id' => 'a']]],
            'sem corpo' => ['', []],
            'texto solto' => ['"texto"', []],
        ];
    }

    /** @param  list<array<mixed>>  $expected */
    #[DataProvider('dirtyPages')]
    public function test_so_entrega_itens_em_formato_de_objeto(string $body, array $expected): void
    {
        Http::fake(['*/api/main/chats/all/messages*' => Http::response($body, 200, ['Content-Type' => 'application/json'])]);

        $this->assertSame($expected, iterator_to_array($this->messages()->between(now()->subDay(), now()), false));
    }
}
