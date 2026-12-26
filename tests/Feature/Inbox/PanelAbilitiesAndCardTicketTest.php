<?php

namespace Tests\Feature\Inbox;

use App\Models\User;
use App\Services\Inbox\TicketPanel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

use function array_keys;
use function array_unique;
use function array_values;

class PanelAbilitiesAndCardTicketTest extends TestCase
{
    use RefreshDatabase;

    public function test_sem_ticket_nenhuma_das_seis_permissoes_vale(): void
    {
        $abilities = app(TicketPanel::class)->abilities(User::factory()->create(), null);

        $this->assertSame(
            ['canClaim', 'canClose', 'canReply', 'canTransfer', 'canTransferToPerson', 'canTakeover'],
            array_keys($abilities),
        );
        $this->assertSame([false], array_values(array_unique($abilities)));
    }
}
