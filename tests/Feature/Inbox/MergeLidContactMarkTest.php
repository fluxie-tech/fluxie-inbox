<?php

namespace Tests\Feature\Inbox;

use App\Enums\TicketStatus;
use App\Events\ContactUpdated;
use App\Events\TicketUpdated;
use App\Models\BotSession;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Services\Inbox\LastInboundMark;
use App\Services\Inbox\MergeLidContact;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_fill_keys;

class MergeLidContactMarkTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{?int, ?int, int, int, int}> minuto do que fica, do que perde, e o esperado: mais novo, mais antigo, o do que fica */
    public static function minutosDosTickets(): array
    {
        return [
            'o que perde é mais novo' => [5, 9, 9, 5, 5],
            'o que perde é mais antigo' => [9, 5, 9, 5, 9],
            'só o que perde tem' => [null, 5, 5, 5, 5],
            'só o que fica tem' => [5, null, 5, 5, 5],
        ];
    }

    #[DataProvider('minutosDosTickets')]
    public function test_fusao_de_tickets_junta_as_marcas_de_tempo_dos_dois(?int $survivorMinute, ?int $loserMinute, int $later, int $earlier, int $survivors): void
    {
        $base = CarbonImmutable::parse('2026-10-30 10:00:00', 'UTC');
        $marks = fn (?int $minute): array => array_fill_keys(['last_inbound_at', 'last_outbound_at', 'first_human_reply_at', 'auto_close_paused_at'], $minute === null ? null : $base->addMinutes($minute));
        $channel = Channel::factory()->create();
        $phone = Contact::factory()->create();
        $lid = Contact::factory()->create();
        $survivor = Ticket::factory()->create(['channel_id' => $channel->id, 'contact_id' => $phone->id, 'status' => TicketStatus::AGUARDANDO, 'opened_at' => $base->subHour(), ...$marks($survivorMinute)]);
        Ticket::factory()->create(['channel_id' => $channel->id, 'contact_id' => $lid->id, 'status' => TicketStatus::AGUARDANDO, 'opened_at' => $base, ...$marks($loserMinute)]);

        app(MergeLidContact::class)($phone, $lid);

        $kept = $survivor->fresh();
        $this->assertEquals($base->addMinutes($later), $kept?->last_inbound_at);
        $this->assertEquals($base->addMinutes($later), $kept->last_outbound_at);
        $this->assertEquals($base->addMinutes($earlier), $kept->first_human_reply_at);
        $this->assertEquals($base->addMinutes($survivors), $kept->auto_close_paused_at);
    }

    public function test_ticket_que_perde_a_fusao_encerra_abandona_o_bot_e_avisa_as_telas(): void
    {
        $channel = Channel::factory()->create();
        $phone = Contact::factory()->create(['nickname' => null]);
        $lid = Contact::factory()->create(['nickname' => null]);
        Contact::query()->whereKey($lid->id)->update(['nickname' => 'Do lid']); // outro processo, antes das travas da fusão
        $survivor = Ticket::factory()->create(['channel_id' => $channel->id, 'contact_id' => $phone->id, 'status' => TicketStatus::AGUARDANDO, 'opened_at' => now()->subHour()]);
        $loser = Ticket::factory()->create(['channel_id' => $channel->id, 'contact_id' => $lid->id, 'status' => TicketStatus::AGUARDANDO, 'opened_at' => now()]);
        $session = BotSession::factory()->create(['ticket_id' => $loser->id, 'waiting' => 'resposta', 'expires_at' => now()->addHour()]);
        LastInboundMark::note($survivor->id, 10);
        Event::fake([TicketUpdated::class, ContactUpdated::class]);

        app(MergeLidContact::class)($phone, $lid);

        $abandoned = $session->fresh();
        $this->assertSame(BotSession::ABANDONED, $abandoned?->state);
        $this->assertNull($abandoned?->waiting);
        $this->assertNull($abandoned->expires_at);
        $this->assertSame(['into_ticket_id' => $survivor->id], TicketEvent::query()->where('ticket_id', $loser->id)->where('type', 'merged')->sole()->payload);
        Event::assertDispatched(TicketUpdated::class, fn (TicketUpdated $e): bool => $e->ticketId === $survivor->id);
        Event::assertDispatched(TicketUpdated::class, fn (TicketUpdated $e): bool => $e->ticketId === $loser->id);
        Event::assertDispatched(ContactUpdated::class, fn (ContactUpdated $e): bool => $e->contactId === $lid->id);
        $this->assertNull(Cache::get('presence-last-in:'.$survivor->id));
        $this->assertSame('Do lid', $phone->nickname);
    }
}
