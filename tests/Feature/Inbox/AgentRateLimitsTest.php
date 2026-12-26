<?php

namespace Tests\Feature\Inbox;

use App\Models\User;
use App\Services\Inbox\AgentRateLimits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function range;

class AgentRateLimitsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['security.send_message_per_minute' => 5]);
    }

    public function test_reservar_tres_deixa_dois(): void
    {
        $u = User::factory()->create();
        $limits = app(AgentRateLimits::class);

        $this->assertFalse($limits->reserveSends($u, 6), 'não cabe: não gasta nada');
        $this->assertTrue($limits->canSend($u, 5));
        $this->assertTrue($limits->reserveSends($u, 3));
        $this->assertTrue($limits->canSend($u, 2));
        $this->assertFalse($limits->canSend($u, 3));
    }

    /** @return array<string, array{string, int, string}> */
    public static function tetosDePresenca(): array
    {
        return [
            'digitando' => ['allowPresence', 20, 'allowPresenceOff'],
            'parou de digitar' => ['allowPresenceOff', 60, 'allowPresence'],
        ];
    }

    #[DataProvider('tetosDePresenca')]
    public function test_presenca_tem_teto_por_minuto_por_pessoa_e_separado_do_outro_sinal(string $signal, int $max, string $other): void
    {
        $this->freezeSecond();
        [$u, $colleague] = User::factory()->count(2)->create()->all();
        $limits = app(AgentRateLimits::class);

        foreach (range(1, $max) as $unused) {
            $this->assertTrue($limits->{$signal}($u));
        }

        $this->assertFalse($limits->{$signal}($u));
        $this->assertTrue($limits->{$other}($u));
        $this->assertTrue($limits->{$signal}($colleague));
    }
}
