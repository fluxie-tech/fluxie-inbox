<?php

namespace Tests\Feature\History;

use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Livewire\Audit\Index as AuditIndex;
use App\Livewire\History\Index;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Services\Inbox\HistoryTicketView;
use App\Support\TicketTimeline;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

use function array_filter;
use function array_map;
use function array_values;
use function range;
use function str_contains;

class HistoryTimelineTest extends TestCase
{
    use RefreshDatabase;

    private Channel $channel;

    private Sector $sector;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();

        // Meio-dia em São Paulo: com o relógio real, perto da meia-noite local a mensagem de um minuto atrás já é de ontem.
        $this->travelTo('2026-12-11 15:00:00');
        $this->channel = Channel::factory()->create();
        $this->sector = Sector::factory()->create(['name' => 'Comercial']);
        $this->agent = User::factory()->create();
        $this->agent->sectors()->attach($this->sector);
    }

    private function closed(string $name, ?Sector $sector = null): Ticket
    {
        return Ticket::factory()->create([
            'channel_id' => $this->channel->id,
            'contact_id' => Contact::factory()->create(['name' => $name])->id,
            'status' => TicketStatus::ENCERRADO,
            'closed_at' => now()->subHour(),
            'sector_id' => ($sector ?? $this->sector)->id,
        ]);
    }

    public function test_historico_so_lista_o_que_mudou_o_ticket_em_frases(): void
    {
        $ticket = $this->closed('Joaquim');
        $financeiro = Sector::factory()->create(['name' => 'Financeiro']);
        TicketEvent::create(['ticket_id' => $ticket->id, 'type' => 'message_in', 'payload' => ['message_id' => 55]]);
        TicketEvent::create(['ticket_id' => $ticket->id, 'type' => 'message_out', 'actor_user_id' => $this->agent->id, 'payload' => ['message_id' => 56]]);
        TicketEvent::create(['ticket_id' => $ticket->id, 'type' => 'transferred', 'actor_user_id' => $this->agent->id, 'payload' => ['from_sector' => $this->sector->id, 'to_sector' => $financeiro->id]]);

        Livewire::actingAs($this->agent)->test(Index::class)->call('select', $ticket->id)
            ->assertSee('transferiu de Comercial para Financeiro')
            ->assertDontSee('Mensagem enviada')
            ->assertDontSee('Mensagem recebida')
            ->assertDontSee('message_id');
    }

    public function test_auditoria_mantem_todos_os_eventos_sem_json(): void
    {
        $ticket = $this->closed('Joaquim');
        TicketEvent::create(['ticket_id' => $ticket->id, 'type' => 'message_in', 'payload' => ['message_id' => 55]]);
        TicketEvent::create(['ticket_id' => $ticket->id, 'type' => 'message_out', 'actor_user_id' => $this->agent->id, 'payload' => ['message_id' => 56]]);

        Livewire::actingAs(User::factory()->admin()->create())->test(AuditIndex::class)
            ->assertSee('recebeu uma mensagem')
            ->assertSee('enviou uma mensagem')
            ->assertDontSee('message_id');
    }

    public function test_historico_mostra_o_bot_em_portugues_e_esconde_tipo_desconhecido(): void
    {
        $ticket = $this->closed('Joaquim');
        TicketEvent::create(['ticket_id' => $ticket->id, 'type' => 'bot_started', 'payload' => ['workflow_version_id' => 2]]);
        TicketEvent::create(['ticket_id' => $ticket->id, 'type' => 'algo_novo', 'payload' => ['x' => 1]]);

        Livewire::actingAs($this->agent)->test(Index::class)->call('select', $ticket->id)
            ->assertSee('Automação iniciou o atendimento')
            ->assertDontSee('algo_novo')
            ->assertDontSee('workflow_version_id');
    }

    public function test_auditoria_mostra_tipo_desconhecido_sem_json(): void
    {
        $ticket = $this->closed('Joaquim');
        TicketEvent::create(['ticket_id' => $ticket->id, 'type' => 'algo_novo', 'payload' => ['coisa' => 1]]);
        TicketEvent::create(['ticket_id' => $ticket->id, 'type' => 'bot_started', 'payload' => ['workflow_version_id' => 2]]);

        Livewire::actingAs(User::factory()->admin()->create())->test(AuditIndex::class)
            ->assertSee('algo_novo')
            ->assertSee('iniciou o atendimento')
            ->assertDontSee('coisa')
            ->assertDontSee('workflow_version_id');
    }

    public function test_ticket_pela_url_abre_quando_o_usuario_pode_ver(): void
    {
        $ticket = $this->closed('Cliente Da Url');

        Livewire::actingAs($this->agent)->withQueryParams(['ticketId' => $ticket->id])->test(Index::class)
            ->assertSet('ticketId', $ticket->id)
            ->assertSee('Cliente Da Url');
    }

    /** @return array{0: Ticket, 1: Message, 2: Message} */
    private function conversation(): array
    {
        $ticket = $this->closed('Joaquim');
        $first = Message::factory()->create(['ticket_id' => $ticket->id, 'body' => 'Bom dia, preciso de ajuda', 'sent_at' => now()->subDay()]);
        $second = Message::factory()->create([
            'ticket_id' => $ticket->id,
            'direction' => MessageDirection::OUT,
            'origin' => MessageOrigin::PAINEL,
            'author_user_id' => $this->agent->id,
            'body' => 'Claro, o que houve?',
            'sent_at' => now()->subMinute(),
            'quoted_wa_message_id' => $first->wa_message_id,
            'quoted_snapshot' => ['author' => 'Joaquim', 'excerpt' => 'Bom dia, preciso de ajuda'],
        ]);

        return [$ticket, $first, $second];
    }

    public function test_conversa_do_historico_desenha_dias_bolhas_e_citacao_ancorada(): void
    {
        [$ticket, $first] = $this->conversation();

        Livewire::actingAs($this->agent)->test(Index::class)->call('select', $ticket->id)
            ->assertSeeInOrder(['Ontem', 'Bom dia, preciso de ajuda', 'Hoje', 'Claro, o que houve?'], false)
            ->assertSeeHtml('data-quote-target="'.$first->id.'"');
    }

    public function test_for_devolve_a_conversa_montada_e_as_ancoras_das_citadas(): void
    {
        [$ticket, $first, $second] = $this->conversation();

        $view = app(HistoryTicketView::class)->for($this->agent, $ticket->id);

        $this->assertSame(['day', 'message', 'day', 'message'], array_map(fn ($row) => $row->kind, $view['conversation']));
        $this->assertSame([$first->wa_message_id => $first->id, $second->wa_message_id => $second->id], $view['quoted']);
        $this->assertInstanceOf(TicketTimeline::class, $view['timeline']);
    }

    public function test_for_intercala_so_os_eventos_da_conversa_na_linha_do_tempo(): void
    {
        [$ticket] = $this->conversation();
        $ana = User::factory()->create(['name' => 'Ana']);
        $this->ticketEvent($ticket, 'claimed', now()->subHours(2), $ana);
        $this->ticketEvent($ticket, 'bot_handoff', now()->subHours(2), null, ['sector_id' => $this->sector->id]);
        $this->ticketEvent($ticket, 'sla_breached', now()->subHours(2));

        $view = app(HistoryTicketView::class)->for($this->agent, $ticket->id);

        $this->assertSame(['day', 'message', 'day', 'event', 'message'], array_map(fn ($row) => $row->kind, $view['conversation']));
        $this->assertSame('Ana assumiu', $view['conversation'][3]->sentence);
        // O painel de eventos segue com o que mudou o ticket.
        $this->assertContains('claimed', $view['events']->pluck('type')->all());
    }

    public function test_com_mais_mensagens_que_o_limite_os_eventos_de_antes_da_primeira_carregada_ficam_de_fora(): void
    {
        $ticket = $this->closed('Joaquim');
        $start = now()->subDays(2)->startOfMinute();
        foreach (range(0, HistoryTicketView::MESSAGE_LIMIT) as $i) {
            Message::factory()->create(['ticket_id' => $ticket->id, 'sent_at' => $start->copy()->addMinutes($i)]);
        }
        // A mensagem 0 ficou de fora (são 201): o evento de antes da 1ª carregada some; o da hora exata dela e o de depois aparecem.
        $this->ticketEvent($ticket, 'claimed', $start->copy()->addSeconds(10), User::factory()->create(['name' => 'Ana']));
        $this->ticketEvent($ticket, 'claimed', $start->copy()->addMinute(), User::factory()->create(['name' => 'Bia']));
        $this->ticketEvent($ticket, 'claimed', $start->copy()->addMinutes(100), User::factory()->create(['name' => 'Cris']));

        $view = app(HistoryTicketView::class)->for($this->agent, $ticket->id);

        $this->assertTrue($view['hasMore']);
        $this->assertSame(['Bia assumiu', 'Cris assumiu'], array_values(array_map(fn ($row) => $row->sentence, array_filter($view['conversation'], fn ($row) => $row->kind === 'event'))));
    }

    public function test_com_exatamente_o_limite_de_mensagens_nao_ha_anteriores(): void
    {
        $ticket = $this->closed('Joaquim');
        $start = now()->subDays(2)->startOfMinute();
        foreach (range(1, HistoryTicketView::MESSAGE_LIMIT) as $i) {
            Message::factory()->create(['ticket_id' => $ticket->id, 'sent_at' => $start->copy()->addMinutes($i)]);
        }

        $view = app(HistoryTicketView::class)->for($this->agent, $ticket->id);

        $this->assertFalse($view['hasMore']);
        $this->assertCount(HistoryTicketView::MESSAGE_LIMIT, $view['quoted']);
    }

    public function test_sem_ticket_ou_com_ticket_fora_do_historico_nao_ha_anteriores(): void
    {
        $open = Ticket::factory()->create(['channel_id' => $this->channel->id, 'status' => TicketStatus::AGUARDANDO, 'sector_id' => $this->sector->id]);

        foreach ([null, $open->id] as $id) {
            $view = app(HistoryTicketView::class)->for($this->agent, $id);

            $this->assertNull($view['ticket']);
            $this->assertFalse($view['hasMore']);
            $this->assertNull($view['closer']);
        }
    }

    public function test_quem_encerrou_e_o_autor_do_ultimo_evento_de_encerramento(): void
    {
        $ticket = $this->closed('Joaquim');
        $ana = User::factory()->create(['name' => 'Ana']);
        $bia = User::factory()->create(['name' => 'Bia']);
        $this->ticketEvent($ticket, 'closed', now()->subHours(3), $ana);
        $this->ticketEvent($ticket, 'claimed', now()->subHours(2), $bia);

        $this->assertSame('Ana', app(HistoryTicketView::class)->for($this->agent, $ticket->id)['closer']);
    }

    public function test_o_ticket_traz_etiquetas_e_reacoes_de_uma_vez(): void
    {
        [$ticket] = $this->conversation();
        Message::query()->where('ticket_id', $ticket->id)->each(fn (Message $m) => $m->reactions()->create(['by' => 'contact', 'emoji' => '👍', 'reacted_at' => now()]));

        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });
        $view = app(HistoryTicketView::class)->for($this->agent, $ticket->id);

        $this->assertTrue($view['ticket']->contact->relationLoaded('tags'));
        $this->assertCount(1, array_filter($queries, fn (string $sql) => str_contains($sql, 'message_reactions')));
    }

    public function test_ticket_pela_url_de_outro_setor_nao_abre(): void
    {
        $foreign = $this->closed('Cliente Alheio', Sector::factory()->create(['name' => 'Outro']));

        Livewire::actingAs($this->agent)->withQueryParams(['ticketId' => $foreign->id])->test(Index::class)
            ->assertDontSee('Cliente Alheio');
    }

    public function test_ticket_aberto_pela_url_nao_abre(): void
    {
        $open = Ticket::factory()->create([
            'channel_id' => $this->channel->id,
            'contact_id' => Contact::factory()->create(['name' => 'Cliente Aberto'])->id,
            'status' => TicketStatus::AGUARDANDO,
            'sector_id' => $this->sector->id,
        ]);

        Livewire::actingAs($this->agent)->withQueryParams(['ticketId' => $open->id])->test(Index::class)
            ->assertDontSee('Cliente Aberto');
    }
}
