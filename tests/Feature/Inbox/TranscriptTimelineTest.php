<?php

namespace Tests\Feature\Inbox;

use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\User;
use App\Services\Inbox\MessageView;
use App\Services\Inbox\TimelineRow;
use App\Services\Inbox\TranscriptTimeline;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use LogicException;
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
        return Message::factory()->for($this->ticket)->create($attributes + ['sent_at' => CarbonImmutable::parse($at, $tz)->utc()]);
    }

    private function note(string $at): TicketNote
    {
        return TicketNote::factory()->for($this->ticket)->create(['created_at' => CarbonImmutable::parse($at, self::TZ)->utc()]);
    }

    /**
     * @param  list<Message>  $messages
     * @param  list<TicketNote>  $notes
     * @param  array{at: CarbonInterface, message: ?Message}|null  $lead
     * @return list<TimelineRow>
     */
    private function build(array $messages, array $notes = [], ?User $viewer = null, bool $readonly = false, ?array $lead = null): array
    {
        $messages = (new Collection($messages))->each(fn (Message $m) => $m->load(['contact', 'author']));

        return (new TranscriptTimeline)->build($messages, new Collection($notes), self::TZ, $this->now, $viewer, $readonly, $lead);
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
        $this->assertSame([null, null, null], array_map(fn (TimelineRow $r) => $r->author, $items));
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
        $this->assertNull($items[2]->author);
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
        ], [], $me));

        $this->assertSame(['Você', 'Maria Souza', 'Equipe'], array_map(fn (TimelineRow $r) => $r->author, $items));
    }

    public function test_mensagem_do_cliente_nao_leva_nome(): void
    {
        $contact = Contact::factory()->create(['name' => null]);
        $ticket = Ticket::factory()->for($contact)->for($this->ticket->channel)->create();
        $message = Message::factory()->for($ticket)->create(['sent_at' => $this->now]);

        $items = $this->items($this->build([$message]));

        $this->assertNull($items[0]->author);
        $this->assertFalse($items[0]->continues);
    }

    public function test_automacao_e_celular_nao_tem_linha_de_autor(): void
    {
        $items = $this->items($this->build([
            $this->msg('2026-11-30 10:00', ['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::BOT]),
            $this->msg('2026-11-30 11:00', ['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::FORA_DO_PAINEL]),
        ]));

        $this->assertSame([null, null], array_map(fn (TimelineRow $r) => $r->author, $items));
    }

    public function test_mesmo_autor_na_virada_do_dia_abre_grupo_novo_com_separador(): void
    {
        $rows = $this->build([$this->msg('2026-11-29 23:58'), $this->msg('2026-11-30 00:01')]);

        $this->assertSame(['day', 'message', 'day', 'message'], array_map(fn (TimelineRow $r) => $r->kind, $rows));
        $this->assertFalse($rows[3]->continues);
        $this->assertNull($rows[3]->author);
    }

    public function test_limite_de_300_segundos_continua_e_301_nao(): void
    {
        $items = $this->items($this->build([$this->msg('2026-11-30 10:00:00'), $this->msg('2026-11-30 10:05:00')]));
        $this->assertTrue($items[1]->continues);

        $items = $this->items($this->build([$this->msg('2026-11-30 11:00:00'), $this->msg('2026-11-30 11:05:01')]));
        $this->assertFalse($items[1]->continues);
    }

    public function test_direcao_ou_origem_diferente_nao_continua_mesmo_com_o_mesmo_autor(): void
    {
        $user = User::factory()->create();
        $panel = ['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $user->id];
        $phone = ['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::FORA_DO_PAINEL, 'author_user_id' => $user->id];
        $in = ['direction' => MessageDirection::IN, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $user->id];

        $items = $this->items($this->build([
            $this->msg('2026-11-30 10:00', $panel),
            $this->msg('2026-11-30 10:01', $phone),
            $this->msg('2026-11-30 10:02', $in),
        ]));

        $this->assertSame([false, false, false], array_map(fn (TimelineRow $r) => $r->continues, $items));
    }

    public function test_linha_de_mensagem_traz_a_apresentacao_e_dia_e_nota_nao(): void
    {
        $rows = $this->build([$this->msg('2026-11-30 10:00')], [$this->note('2026-11-30 10:01')]);

        foreach ($rows as $row) {
            $row->kind === 'message' ? $this->assertInstanceOf(MessageView::class, $row->view) : $this->assertNull($row->view);
        }
    }

    public function test_somente_leitura_nao_consulta_permissao(): void
    {
        $me = User::factory()->create();
        $messages = [$this->msg('2026-11-30 10:00', ['wa_message_id' => 'W1']), $this->msg('2026-11-30 10:01', ['wa_message_id' => 'W2'])];
        $calls = [];
        Gate::after(function ($user, $ability) use (&$calls) {
            $calls[] = $ability;
        });

        $loaded = (new Collection($messages))->each(fn (Message $m) => $m->load(['contact', 'author']));
        DB::enableQueryLog();
        $rows = (new TranscriptTimeline)->build($loaded, new Collection, self::TZ, $this->now, $me, true);
        $queries = DB::getQueryLog();

        $this->assertSame([], $calls);
        $this->assertSame([], $queries);
        foreach ($this->items($rows) as $row) {
            foreach (['hasMenu', 'canReact', 'canEdit', 'canRevoke', 'canNote'] as $field) {
                $this->assertFalse($row->view->$field, $field);
            }
            $this->assertSame('none', $row->view->resend);
        }
    }

    public function test_usa_o_ticket_da_pagina_sem_carga_preguicosa(): void
    {
        $me = User::factory()->create(['role' => UserRole::ADMIN]);
        $this->ticket->update(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $me->id]);
        $this->ticket->channel()->update(['active' => true]);
        $ticket = Ticket::query()->with('channel')->findOrFail($this->ticket->id);
        $this->msg('2026-11-30 10:00', ['wa_message_id' => 'W1']);
        $messages = Message::query()->where('ticket_id', $ticket->id)->get()->each(fn (Message $m) => $m->load(['contact', 'author']));

        Model::preventLazyLoading();
        Model::handleLazyLoadingViolationUsing(fn (Model $model, string $relation) => throw new LogicException('Carga preguiçosa: '.$model::class.'::'.$relation));

        $rows = (new TranscriptTimeline)->build($messages, new Collection, self::TZ, $this->now, $me, false, null, $ticket);

        $this->assertTrue($this->items($rows)[0]->view->canReact);
    }

    public function test_lead_continua_o_grupo_e_o_dia(): void
    {
        $lead = $this->msg('2026-11-30 10:00', ['direction' => MessageDirection::IN]);
        $primeira = $this->msg('2026-11-30 10:01', ['direction' => MessageDirection::IN]);

        $rows = $this->build([$primeira], lead: ['at' => $lead->sent_at, 'message' => $lead]);

        $this->assertSame(['message'], array_map(fn (TimelineRow $r) => $r->kind, $rows));
        $this->assertTrue($rows[0]->continues);

        $ontem = $this->msg('2026-11-29 23:59', ['direction' => MessageDirection::IN]);
        $rows = $this->build([$primeira], lead: ['at' => $ontem->sent_at, 'message' => $ontem]);

        $this->assertSame(['day', 'message'], array_map(fn (TimelineRow $r) => $r->kind, $rows));
        $this->assertFalse($rows[1]->continues);

        $nota = $this->note('2026-11-30 10:00');
        $rows = $this->build([$primeira], lead: ['at' => $nota->created_at, 'message' => null]);

        $this->assertSame(['message'], array_map(fn (TimelineRow $r) => $r->kind, $rows));
        $this->assertFalse($rows[0]->continues);
    }
}
