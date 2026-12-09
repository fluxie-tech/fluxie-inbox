<?php

namespace Tests\Feature\Inbox;

use App\Enums\DeliveryStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OutboxStateTest extends TestCase
{
    use RefreshDatabase;

    public function test_aguardando_conexao_e_um_estado_de_entrega_abaixo_de_enviada(): void
    {
        $this->assertSame('queued', DeliveryStatus::QUEUED->value);
        $this->assertLessThan(DeliveryStatus::SENT->rank(), DeliveryStatus::QUEUED->rank());
    }
}
