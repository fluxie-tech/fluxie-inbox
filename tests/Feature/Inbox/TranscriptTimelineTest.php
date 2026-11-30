<?php

namespace Tests\Feature\Inbox;

use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\User;
use App\Services\Inbox\TimelineRow;
use App\Services\Inbox\TranscriptTimeline;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

class TranscriptTimelineTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'America/Sao_Paulo';

    private Ticket $ticket;

    private CarbonImmutable $now;

    protected function setUp(): void
    {
        parent::setUp();

        $this->now = CarbonImmutable::parse('2026-11-30 15:00', self::TZ);
        $this->ticket = Ticket::factory()
            ->for(Contact::factory()->create())
            ->for(Channel::factory()->create())
            ->create();
    }

    /** @param array<string, mixed> $attributes */
    private function msg(string $at, array $attributes = [], string $tz = self::TZ): Message
    {
        return Message::factory()->for($this->ticket)->create($attributes + ['sent_at' => CarbonImmutable::parse($at, $tz)]);
    }

    private function note(string $at): TicketNote
    {
        return TicketNote::factory()->for($this->ticket)->create(['created_at' => CarbonImmutable::parse($at, self::TZ)]);
    }

    /**
     * @param  list<Message>  $messages
     * @param  list<TicketNote>  $notes
     * @return list<TimelineRow>
     */
    private function build(array $messages, array $notes = [], ?int $viewerId = null): array
    {
        $messages = (new Collection($messages))->each(fn (Message $m) => $m->load(['contact', 'author']));

        return (new TranscriptTimeline)->build($messages, new Collection($notes), self::TZ, $this->now, $viewerId);
    }

    /**
     * @param  list<TimelineRow>  $rows
     * @return list<TimelineRow>
     */
    private function items(array $rows): array
    {
        return array_values(array_filter($rows, fn (TimelineRow $r) => $r->kind !== 'day'));
    }

    /**
     * @param  list<TimelineRow>  $rows
     * @return list<string|null>
     */
    private function days(array $rows): array
    {
        return array_values(array_map(fn (TimelineRow $r) => $r->dayLabel, array_filter($rows, fn (TimelineRow $r) => $r->kind === 'day')));
    }

    public function test_separa_dias_com_hoje_ontem_e_dia_da_semana(): void
    {
        $rows = $this->build([$this->msg('2026-11-24 10:00'), $this->msg('2026-11-29 10:00'), $this->msg('2026-11-30 10:00')]);

        $this->assertSame(['ter., 24/11', 'Ontem', 'Hoje'], $this->days($rows));
        $this->assertSame('day', $rows[0]->kind);
    }

    public function test_outro_ano_mostra_a_data_completa(): void
    {
        $this->assertSame(['31/12/2025'], $this->days($this->build([$this->msg('2025-12-31 10:00')])));
    }

    public function test_dia_segue_o_fuso_de_exibicao_e_nao_o_utc(): void
    {
        $this->assertSame(['Ontem'], $this->days($this->build([$this->msg('2026-11-30 02:30', [], 'UTC')])));
    }

    public function test_mensagens_seguidas_do_mesmo_autor_formam_grupo(): void
    {
        $items = $this->items($this->build([$this->msg('2026-11-30 15:00'), $this->msg('2026-11-30 15:02'), $this->msg('2026-11-30 15:04')]));

        $this->assertSame([false, true, true], array_map(fn (TimelineRow $r) => $r->continues, $items));
        $this->assertSame([$this->ticket->contact->label(), null, null], array_map(fn (TimelineRow $r) => $r->author, $items));
    }

    public function test_mais_de_cinco_minutos_abre_grupo_novo(): void
    {
        $items = $this->items($this->build([$this->msg('2026-11-30 15:00'), $this->msg('2026-11-30 15:06')]));

        $this->assertSame([false, false], array_map(fn (TimelineRow $r) => $r->continues, $items));
    }

    public function test_nota_quebra_o_grupo(): void
    {
        $items = $this->items($this->build([$this->msg('2026-11-30 15:00'), $this->msg('2026-11-30 15:02')], [$this->note('2026-11-30 15:01')]));

        $this->assertSame(['message', 'note', 'message'], array_map(fn (TimelineRow $r) => $r->kind, $items));
        $this->assertFalse($items[2]->continues);
        $this->assertNotNull($items[2]->author);
    }

    public function test_autor_da_equipe_e_voce_o_colega_ou_equipe(): void
    {
        $me = User::factory()->create();
        $colleague = User::factory()->create(['name' => 'Maria Souza']);
        $out = ['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL];

        $items = $this->items($this->build([
            $this->msg('2026-11-30 10:00', $out + ['author_user_id' => $me->id]),
            $this->msg('2026-11-30 11:00', $out + ['author_user_id' => $colleague->id]),
            $this->msg('2026-11-30 12:00', $out + ['author_user_id' => null]),
        ], [], $me->id));

        $this->assertSame(['Você', 'Maria Souza', 'Equipe'], array_map(fn (TimelineRow $r) => $r->author, $items));
    }

    public function test_cliente_sem_nome_usa_o_telefone(): void
    {
        $contact = Contact::factory()->create(['name' => null]);
        $ticket = Ticket::factory()->for($contact)->for($this->ticket->channel)->create();
        $message = Message::factory()->for($ticket)->create(['sent_at' => $this->now]);

        $items = $this->items($this->build([$message]));

        $this->assertSame($contact->label(), $items[0]->author);
    }

    public function test_automacao_e_celular_nao_tem_linha_de_autor(): void
    {
        $items = $this->items($this->build([
            $this->msg('2026-11-30 10:00', ['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::BOT]),
            $this->msg('2026-11-30 11:00', ['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::FORA_DO_PAINEL]),
        ]));

        $this->assertSame([null, null], array_map(fn (TimelineRow $r) => $r->author, $items));
    }
}
