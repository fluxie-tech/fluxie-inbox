<?php

namespace Tests\Feature\Inbox;

use App\Enums\TicketStatus;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Ticket;
use App\Services\Inbox\LastInboundMark;
use App\Services\Inbox\MergeLidContact;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class MergeLidContactMarkTest extends TestCase
{
    use RefreshDatabase;

    public function test_fusao_de_tickets_apaga_a_marca_do_visto_do_ticket_que_fica(): void
    {
        $channel = Channel::factory()->create();
        $phone = Contact::factory()->create();
        $lid = Contact::factory()->create();
        $survivor = Ticket::factory()->create(['channel_id' => $channel->id, 'contact_id' => $phone->id, 'status' => TicketStatus::AGUARDANDO, 'opened_at' => now()->subHour()]);
        Ticket::factory()->create(['channel_id' => $channel->id, 'contact_id' => $lid->id, 'status' => TicketStatus::AGUARDANDO, 'opened_at' => now()]);
        LastInboundMark::note($survivor->id, 10);

        app(MergeLidContact::class)($phone, $lid);

        $this->assertNull(Cache::get('presence-last-in:'.$survivor->id));
    }
}
