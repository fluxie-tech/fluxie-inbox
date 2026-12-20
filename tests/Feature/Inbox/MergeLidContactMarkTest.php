<?php

namespace Tests\Feature\Inbox;

use App\Actions\Contacts\ContactTags;
use App\Enums\TicketStatus;
use App\Events\ContactUpdated;
use App\Events\TicketUpdated;
use App\Models\BotSession;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Tag;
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

    public function test_fusao_avisa_as_telas_que_o_lid_apagado_saiu(): void
    {
        $phone = Contact::factory()->create();
        $lid = Contact::factory()->create();
        Event::fake([ContactUpdated::class]);

        app(MergeLidContact::class)($phone, $lid);

        $this->assertDatabaseMissing('contacts', ['id' => $lid->id]);
        Event::assertDispatched(ContactUpdated::class, fn (ContactUpdated $e) => $e->contactId === $lid->id);
    }

    /** @return array<string, array{string, ?int, ?int, ?int}> campo, minuto do ticket que fica, minuto do que perde, minuto esperado */
    public static function camposDosTickets(): array
    {
        return [
            'última entrada: só o que fica' => ['last_inbound_at', 5, null, 5],
            'última entrada: só o que perde' => ['last_inbound_at', null, 5, 5],
            'última entrada: vale a mais nova (perde)' => ['last_inbound_at', 5, 9, 9],
            'última entrada: vale a mais nova (fica)' => ['last_inbound_at', 9, 5, 9],
            'última saída: só o que fica' => ['last_outbound_at', 5, null, 5],
            'última saída: só o que perde' => ['last_outbound_at', null, 5, 5],
            'última saída: vale a mais nova (perde)' => ['last_outbound_at', 5, 9, 9],
            'última saída: vale a mais nova (fica)' => ['last_outbound_at', 9, 5, 9],
            'primeira resposta: só o que fica' => ['first_human_reply_at', 5, null, 5],
            'primeira resposta: só o que perde' => ['first_human_reply_at', null, 5, 5],
            'primeira resposta: vale a mais antiga (perde)' => ['first_human_reply_at', 9, 5, 5],
            'primeira resposta: vale a mais antiga (fica)' => ['first_human_reply_at', 5, 9, 5],
            'primeira resposta: nenhuma' => ['first_human_reply_at', null, null, null],
            'pausa do encerramento: vale a do que fica' => ['auto_close_paused_at', 5, 9, 5],
            'pausa do encerramento: só a do que perde' => ['auto_close_paused_at', null, 9, 9],
            'pausa do encerramento: só a do que fica' => ['auto_close_paused_at', 5, null, 5],
        ];
    }

    #[DataProvider('camposDosTickets')]
    public function test_fusao_de_tickets_junta_as_marcas_de_tempo_dos_dois(string $field, ?int $survivorMinute, ?int $loserMinute, ?int $expectedMinute): void
    {
        $base = CarbonImmutable::parse('2026-10-30 10:00:00', 'UTC');
        $at = fn (?int $minute): ?CarbonImmutable => $minute === null ? null : $base->addMinutes($minute);
        $channel = Channel::factory()->create();
        $phone = Contact::factory()->create();
        $lid = Contact::factory()->create();
        $survivor = Ticket::factory()->create(['channel_id' => $channel->id, 'contact_id' => $phone->id, 'status' => TicketStatus::AGUARDANDO, 'assigned_user_id' => null, 'opened_at' => $base->subHour(), $field => $at($survivorMinute)]);
        Ticket::factory()->create(['channel_id' => $channel->id, 'contact_id' => $lid->id, 'status' => TicketStatus::AGUARDANDO, 'assigned_user_id' => null, 'opened_at' => $base, $field => $at($loserMinute)]);

        app(MergeLidContact::class)($phone, $lid);

        $this->assertEquals($at($expectedMinute), $survivor->fresh()?->{$field});
    }

    public function test_ticket_que_perde_a_fusao_encerra_abandona_o_bot_e_avisa_as_telas(): void
    {
        Event::fake([TicketUpdated::class, ContactUpdated::class]);
        $channel = Channel::factory()->create();
        $phone = Contact::factory()->create();
        $lid = Contact::factory()->create();
        $survivor = Ticket::factory()->create(['channel_id' => $channel->id, 'contact_id' => $phone->id, 'status' => TicketStatus::AGUARDANDO, 'opened_at' => now()->subHour()]);
        $loser = Ticket::factory()->create(['channel_id' => $channel->id, 'contact_id' => $lid->id, 'status' => TicketStatus::AGUARDANDO, 'opened_at' => now()]);
        $session = BotSession::factory()->create(['ticket_id' => $loser->id, 'waiting' => 'resposta', 'expires_at' => now()->addHour()]);

        app(MergeLidContact::class)($phone, $lid);

        $abandoned = $session->fresh();
        $this->assertSame(BotSession::ABANDONED, $abandoned?->state);
        $this->assertNull($abandoned?->waiting);
        $this->assertNull($abandoned->expires_at);
        $this->assertSame(['into_ticket_id' => $survivor->id], TicketEvent::query()->where('ticket_id', $loser->id)->where('type', 'merged')->sole()->payload);
        Event::assertDispatched(TicketUpdated::class, fn (TicketUpdated $e): bool => $e->ticketId === $survivor->id);
        Event::assertDispatched(TicketUpdated::class, fn (TicketUpdated $e): bool => $e->ticketId === $loser->id);
    }

    /** @return array<string, array{string, string, string}> espera do que fica, espera do que perde, de quem é a espera guardada */
    public static function esperasDosTickets(): array
    {
        return ['a mais antiga é a do que fica' => ['09:00', '09:30', '09:00'], 'a mais antiga é a do que perde' => ['09:30', '09:00', '09:00']];
    }

    #[DataProvider('esperasDosTickets')]
    public function test_fusao_guarda_a_espera_mais_antiga_seja_de_quem_for(string $survivorWait, string $loserWait, string $expected): void
    {
        $at = fn (string $time): CarbonImmutable => CarbonImmutable::parse("2026-10-30 {$time}:00", 'UTC');
        $channel = Channel::factory()->create();
        $phone = Contact::factory()->create();
        $lid = Contact::factory()->create();
        $survivor = Ticket::factory()->create(['channel_id' => $channel->id, 'contact_id' => $phone->id, 'status' => TicketStatus::AGUARDANDO, 'opened_at' => $at('08:00'), 'waiting_since' => $at($survivorWait), 'last_outbound_at' => null]);
        Ticket::factory()->create(['channel_id' => $channel->id, 'contact_id' => $lid->id, 'status' => TicketStatus::AGUARDANDO, 'opened_at' => $at('08:30'), 'waiting_since' => $at($loserWait)]);

        app(MergeLidContact::class)($phone, $lid);

        $this->assertEquals($at($expected), $survivor->fresh()?->waiting_since);
    }

    public function test_fusao_le_o_perfil_do_lid_depois_das_travas(): void
    {
        $phone = Contact::factory()->create(['nickname' => null]);
        $lid = Contact::factory()->create(['nickname' => null]);
        Contact::query()->whereKey($lid->id)->update(['nickname' => 'Do lid']);

        app(MergeLidContact::class)($phone, $lid);

        $this->assertSame('Do lid', $phone->nickname);
    }

    public function test_telefone_com_mais_etiquetas_que_o_limite_nao_ganha_as_do_lid(): void
    {
        $phoneTags = Tag::factory()->contato()->count(ContactTags::MAX_TAGS + 1)->create();
        $phone = Contact::factory()->create();
        $lid = Contact::factory()->create();
        $phone->tags()->attach($phoneTags->pluck('id')->all());
        $lid->tags()->attach(Tag::factory()->contato()->create()->id);

        app(MergeLidContact::class)($phone, $lid);

        $this->assertSame(ContactTags::MAX_TAGS + 1, $phone->tags()->count());
    }
}
