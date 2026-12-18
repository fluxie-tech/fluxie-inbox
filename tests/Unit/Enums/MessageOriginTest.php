<?php

namespace Tests\Unit\Enums;

use App\Enums\MessageOrigin;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function array_combine;
use function array_map;

class MessageOriginTest extends TestCase
{
    /** Mapa explícito: uma origem nova sem entrada aqui derruba o teste e obriga a decidir se é trabalho humano. */
    private const HUMAN = [
        'contato' => false,
        'painel' => true,
        'bot' => false,
        'fora_do_painel' => true,
    ];

    /** @return array<string, array{MessageOrigin}> */
    public static function origins(): array
    {
        return array_combine(
            array_map(fn (MessageOrigin $o): string => $o->value, MessageOrigin::cases()),
            array_map(fn (MessageOrigin $o): array => [$o], MessageOrigin::cases()),
        );
    }

    #[DataProvider('origins')]
    public function test_so_a_equipe_conta_como_resposta_humana(MessageOrigin $origin): void
    {
        $this->assertArrayHasKey($origin->value, self::HUMAN, "Classifique a origem {$origin->value}: ela conta como resposta humana?");
        $this->assertSame(self::HUMAN[$origin->value], $origin->countsAsHumanReply());
    }
}
