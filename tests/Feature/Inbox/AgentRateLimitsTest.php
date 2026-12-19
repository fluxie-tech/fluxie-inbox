<?php

namespace Tests\Feature\Inbox;

use App\Models\User;
use App\Services\Inbox\AgentRateLimits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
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

        $this->assertTrue($limits->reserveSends($u, 3));
        $this->assertTrue($limits->canSend($u, 2));
        $this->assertFalse($limits->canSend($u, 3));
    }

    public function test_reserva_que_nao_cabe_nao_gasta_nada(): void
    {
        $u = User::factory()->create();
        $limits = app(AgentRateLimits::class);

        $this->assertFalse($limits->reserveSends($u, 6));
        $this->assertTrue($limits->canSend($u, 5));
    }

    public function test_reservar_zero_nao_consome_nada(): void
    {
        $u = User::factory()->create();
        $limits = app(AgentRateLimits::class);

        $this->assertTrue($limits->reserveSends($u, 0));
        $this->assertTrue($limits->canSend($u, 5));
        $this->assertSame(0, RateLimiter::availableIn("send-message:{$u->id}"), 'reservar zero não abre a janela');
    }

    public function test_a_janela_de_envio_dura_um_minuto(): void
    {
        $this->freezeSecond();
        $u = User::factory()->create();

        app(AgentRateLimits::class)->reserveSends($u, 1);

        $this->assertSame(60, RateLimiter::availableIn("send-message:{$u->id}"));
    }

    /** @return array<string, array{string, int, string, string}> */
    public static function tetosDePresenca(): array
    {
        return [
            'digitando' => ['allowPresence', 20, 'allowPresenceOff', 'presence'],
            'parou de digitar' => ['allowPresenceOff', 60, 'allowPresence', 'presence-off'],
        ];
    }

    #[DataProvider('tetosDePresenca')]
    public function test_presenca_tem_teto_por_minuto_por_pessoa_e_separado_do_outro_sinal(string $signal, int $max, string $other, string $key): void
    {
        $this->freezeSecond();
        [$u, $colleague] = User::factory()->count(2)->create()->all();
        $limits = app(AgentRateLimits::class);

        foreach (range(1, $max) as $unused) {
            $this->assertTrue($limits->{$signal}($u));
        }

        $this->assertFalse($limits->{$signal}($u));
        $this->assertSame(60, RateLimiter::availableIn("{$key}:{$u->id}"));
        $this->assertTrue($limits->{$other}($u));
        $this->assertTrue($limits->{$signal}($colleague));
    }
}
