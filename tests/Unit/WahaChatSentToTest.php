<?php

namespace Tests\Unit;

use App\Services\Waha\WahaChat;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class WahaChatSentToTest extends TestCase
{
    /** @return array<string, array{array<string, mixed>, ?string}> */
    public static function payloads(): array
    {
        return [
            'webhook traz o to' => [['to' => '5516@c.us'], '5516@c.us'],
            'listagem traz o chat em _data' => [['to' => null, '_data' => ['Info' => ['Chat' => '5516@s.whatsapp.net']]], '5516@c.us'],
            'sem to e sem chat' => [['to' => null], null],
            'chat que não é texto' => [['_data' => ['Info' => ['Chat' => 5]]], null],
        ];
    }

    /** @param  array<string, mixed>  $data */
    #[DataProvider('payloads')]
    public function test_cliente_da_mensagem_enviada(array $data, ?string $expected): void
    {
        $this->assertSame($expected, WahaChat::sentTo($data));
    }
}
