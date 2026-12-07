<?php

namespace Tests\Feature\Inbox;

use App\Models\User;
use App\Services\Inbox\AgentRateLimits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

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
    }
}
