<?php

namespace Tests\Feature\Inbox;

use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\TicketNote;
use App\Models\User;
use App\Services\Inbox\TimelineRow;
use App\Services\Inbox\TranscriptTimeline;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

use function array_filter;
use function array_map;
use function array_values;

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

    private function event(string $at, string $type = 'claimed', ?User $actor = null): TicketEvent
    {
        return $this->ticketEvent($this->ticket, $type, CarbonImmutable::parse($at, self::TZ)->utc(), $actor);
    }

    private function note(string $at): TicketNote
    {
        return TicketNote::factory()->for($this->ticket)->create(['created_at' => CarbonImmutable::parse($at, self::TZ)->utc()]);
    }

    /**
     * @param  list<Message>  $messages
     * @param  list<TicketNote>  $notes
     * @param  array{at: CarbonInterface, message: ?Message}|null  $lead
     * @param  list<TicketEvent>  $events
     * @return list<TimelineRow>
     */
    private function build(array $messages, array $notes = [], ?User $viewer = null, bool $readonly = false, ?array $lead = null, array $events = []): array
    {
        $messages = (new Collection($messages))->each(fn (Message $m) => $m->load(['contact', 'author']));

        return (new TranscriptTimeline)->build($messages, new Collection($notes), self::TZ, $this->now, $viewer, $readonly, $lead, events: (new Collection($events))->each(fn (TicketEvent $e) => $e->load('actor')));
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

    /** @return array<string, array{0: string}> */
    public static function itensDeSistema(): array
    {
        return ['nota' => ['note'], 'evento' => ['event']];
    }

    #[DataProvider('itensDeSistema')]
    public function test_item_de_sistema_quebra_o_grupo(string $kind): void
    {
        $meio = $kind === 'note' ? $this->note('2026-11-30 15:01') : $this->event('2026-11-30 15:01');

        $items = $this->items($this->build([$this->msg('2026-11-30 15:00'), $this->msg('2026-11-30 15:02')], $kind === 'note' ? [$meio] : [], events: $kind === 'event' ? [$meio] : []));

        $this->assertSame(['message', $kind, 'message'], array_map(fn (TimelineRow $r) => $r->kind, $items));
        $this->assertFalse($items[2]->continues);
        $this->assertNull($items[2]->author);
    }

    public function test_evento_vira_linha_por_horario_com_a_frase_da_timeline_e_abre_o_dia(): void
    {
        $ana = User::factory()->create(['name' => 'Ana']);
        $assumiu = $this->event('2026-11-29 23:59', 'claimed', $ana);
        $nota = $this->note('2026-11-30 10:00');
        $empateNota = $this->event('2026-11-30 10:00', 'closed', $ana);
        $mensagem = $this->msg('2026-11-30 10:00');

        $rows = $this->build([$mensagem], [$nota], events: [$empateNota, $assumiu]);

        // No mesmo segundo: mensagem, depois nota, depois evento.
        $this->assertSame(['day', 'event', 'day', 'message', 'note', 'event'], array_map(fn (TimelineRow $r) => $r->kind, $rows));
        $this->assertSame(['Ontem', 'Hoje'], $this->days($rows));
        $this->assertSame('Ana assumiu', $rows[1]->sentence);
        $this->assertSame($assumiu->id, $rows[1]->item?->id);
        $this->assertSame('Ana encerrou', $rows[5]->sentence);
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

    public function test_somente_leitura_nao_consulta_permissao(): void
    {
        $me = User::factory()->create();
        $messages = [$this->msg('2026-11-30 10:00', ['wa_message_id' => 'W1']), $this->msg('2026-11-30 10:01', ['wa_message_id' => 'W2'])];

        $loaded = (new Collection($messages))->each(fn (Message $m) => $m->load(['contact', 'author']));
        $rows = (new TranscriptTimeline)->build($loaded, new Collection, self::TZ, $this->now, $me, true);

        foreach ($this->items($rows) as $row) {
            foreach (['hasMenu', 'canReact', 'canEdit', 'canRevoke'] as $field) {
                $this->assertFalse($row->view->$field, $field);
            }
            $this->assertSame('none', $row->view->resend);
        }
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

    public function test_hora_do_evento_e_os_horarios_dos_dados_da_mensagem_saem_no_fuso_de_exibicao(): void
    {
        $sent = CarbonImmutable::parse('2026-11-30 12:49', self::TZ);
        $message = $this->msg('2026-11-30 12:49', ['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'delivered_at' => $sent->addMinute()->utc(), 'read_at' => $sent->addMinutes(2)->utc()]);
        $event = $this->event('2026-11-30 12:50');

        $rows = $this->items($this->build([$message], events: [$event]));

        // O banco guarda em UTC (15:49); a tela mostra o mesmo horário de Brasília, nas bolhas e nos eventos.
        $this->assertSame('12:50', $rows[1]->time);
        $this->assertSame(['sent' => '30/11 12:49', 'delivered' => '30/11 12:50', 'read' => '30/11 12:51'], $rows[0]->stamps);
    }

    public function test_mensagens_so_continuam_o_grupo_com_o_mesmo_autor(): void
    {
        [$ana, $beto] = [User::factory()->create(), User::factory()->create()];
        $by = fn (User $user): array => ['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $user->id];

        $items = $this->items($this->build([
            $this->msg('2026-11-30 10:00', $by($ana)),
            $this->msg('2026-11-30 10:01', $by($beto)),
            $this->msg('2026-11-30 10:02', $by($beto)),
        ]));

        $this->assertSame([false, false, true], array_map(fn (TimelineRow $r) => $r->continues, $items));
    }

    public function test_dia_nota_e_evento_nao_continuam_grupo_nenhum(): void
    {
        $rows = $this->build(
            [$this->msg('2026-11-30 10:00')],
            [$this->note('2026-11-29 10:00')],
            events: [$this->event('2026-11-30 11:00')],
        );

        $this->assertSame(['day', 'note', 'day', 'message', 'event'], array_map(fn (TimelineRow $r) => $r->kind, $rows));
        $this->assertSame([false, false, false, false, false], array_map(fn (TimelineRow $r) => $r->continues, $rows));
    }

    public function test_entrega_e_leitura_so_aparecem_nas_enviadas_e_ja_registradas(): void
    {
        $at = '2026-11-30 12:49';
        $out = ['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL];
        $sent = CarbonImmutable::parse($at, self::TZ)->utc();

        $rows = $this->items($this->build([
            $this->msg($at, $out + ['delivered_at' => null, 'read_at' => null, 'wa_message_id' => 'W1']),
            $this->msg($at, ['direction' => MessageDirection::IN, 'delivered_at' => $sent, 'read_at' => $sent, 'wa_message_id' => 'W2']),
        ]));

        $this->assertSame(['sent' => '30/11 12:49', 'delivered' => null, 'read' => null], $rows[0]->stamps);
        $this->assertSame(['sent' => '30/11 12:49', 'delivered' => null, 'read' => null], $rows[1]->stamps);
    }
}
