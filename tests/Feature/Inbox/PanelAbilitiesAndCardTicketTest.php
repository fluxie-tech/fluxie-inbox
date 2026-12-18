<?php

namespace Tests\Feature\Inbox;

use App\Models\Channel;
use App\Models\Contact;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Contacts\ContactCardData;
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

    public function test_ficha_diz_se_o_ticket_e_do_contato(): void
    {
        $ticket = Ticket::factory()->create([
            'channel_id' => Channel::factory()->connected()->create()->id,
            'contact_id' => Contact::factory()->create()->id,
        ]);
        $data = app(ContactCardData::class);

        $this->assertTrue($data->hasTicket($ticket->contact_id, $ticket->id));
        $this->assertFalse($data->hasTicket(Contact::factory()->create()->id, $ticket->id));
    }
}
