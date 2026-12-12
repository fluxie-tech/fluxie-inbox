<?php

namespace Tests\Feature\Livewire;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\CloseReason;
use App\Models\Contact;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class InboxUndoTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private Sector $vendas;

    private Sector $financeiro;

    private Channel $channel;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        $this->channel = Channel::factory()->connected()->create();
        $this->vendas = Sector::factory()->create(['name' => 'Vendas']);
        $this->financeiro = Sector::factory()->create(['name' => 'Financeiro']);
        $this->me = User::factory()->create(['role' => UserRole::SUPERVISOR]);
        $this->ticket = $this->ticket(TicketStatus::EM_ATENDIMENTO);
    }

    private function ticket(TicketStatus $status): Ticket
    {
        return Ticket::factory()->create([
            'channel_id' => $this->channel->id,
            'contact_id' => Contact::factory()->create()->id,
            'status' => $status,
            'sector_id' => $this->vendas->id,
            'assigned_user_id' => $status === TicketStatus::EM_ATENDIMENTO ? $this->me->id : null,
        ]);
    }

    /** Faz a ação pelo painel e devolve a tela. */
    /** @return Testable<Inbox> */
    private function act(string $action, ?Ticket $ticket = null): Testable
    {
        $ticket ??= $this->ticket;
        $screen = Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $ticket->id)->call('openPanel', $action);

        return $action === 'transfer'
            ? $screen->set('transferSectorId', $this->financeiro->id)->call('transfer')
            : $screen->set('closeReasonId', (string) CloseReason::query()->where('name', 'Resolvido')->firstOrFail()->id)->call('close');
    }

    /** O evento que a ação gravou. */
    private function lastEvent(?Ticket $ticket = null): int
    {
        return TicketEvent::query()->where('ticket_id', ($ticket ?? $this->ticket)->id)->latest('id')->firstOrFail()->id;
    }

    private function undoToast(int $eventId): \Closure
    {
        return fn (string $event, array $params): bool => ($params['action']['event'] ?? null) === 'ticket-undo'
            && ($params['action']['params']['eventId'] ?? null) === $eventId
            && ($params['duration'] ?? null) === 6000;
    }

    /** @return array<string, array{string, string}> */
    public static function acoes(): array
    {
        return [
            'transferir' => ['transfer', 'Transferência desfeita.'],
            'encerrar' => ['close', 'Encerramento desfeito.'],
        ];
    }

    #[DataProvider('acoes')]
    public function test_desfazer_pelo_aviso_devolve_o_ticket_e_mantem_a_conversa_aberta(string $action, string $text): void
    {
        $screen = $this->act($action);
        $eventId = $this->lastEvent();
        $screen->assertDispatched('toast-show', $this->undoToast($eventId));

        $screen->call('undo', $eventId)
            ->assertDispatched('toast-show', fn (string $event, array $params): bool => ($params['slots']['text'] ?? null) === $text && ($params['dataset']['variant'] ?? null) === 'success')
            ->assertDispatched('ticket-moved')
            ->assertSet('ticketId', $this->ticket->id)
            ->assertSet('lastUndoableEventId', null);

        $ticket = $this->ticket->refresh();
        $this->assertSame(TicketStatus::EM_ATENDIMENTO, $ticket->status);
        $this->assertSame($this->vendas->id, $ticket->sector_id);
        $this->assertSame($this->me->id, $ticket->assigned_user_id);
    }

    /** @return array<string, array{string}> */
    public static function recusas(): array
    {
        return [
            'id diferente do guardado' => ['outro-id'],
            'outra sessão' => ['outra-sessao'],
            'depois de 10 segundos' => ['atrasado'],
        ];
    }

    #[DataProvider('recusas')]
    public function test_desfazer_recusado_avisa_e_nao_mexe_no_ticket(string $case): void
    {
        $screen = $this->act('transfer');
        $eventId = $this->lastEvent();
        $events = TicketEvent::query()->count();

        match ($case) {
            'outro-id' => $screen->call('undo', $eventId + 1),
            'outra-sessao' => $this->otherSession()->call('undo', $eventId),
            default => $this->late($screen, $eventId),
        };

        $this->assertSame($this->financeiro->id, $this->ticket->refresh()->sector_id);
        $this->assertSame($events, TicketEvent::query()->count());
    }

    public function test_desfazer_atrasado_mostra_o_aviso_de_que_o_ticket_mudou(): void
    {
        $screen = $this->act('close');
        $eventId = $this->lastEvent();

        $this->travel(11)->seconds();

        $screen->call('undo', $eventId)
            ->assertDispatched('toast-show', fn (string $event, array $params): bool => ($params['slots']['text'] ?? null) === 'Não dá mais para desfazer: o ticket mudou.' && ($params['dataset']['variant'] ?? null) === 'warning');
        $this->assertSame(TicketStatus::ENCERRADO, $this->ticket->refresh()->status);
    }

    /** @return array<string, array{string}> */
    public static function acoesNaTriagem(): array
    {
        return ['transferir' => ['transfer'], 'encerrar' => ['close']];
    }

    #[DataProvider('acoesNaTriagem')]
    public function test_acao_feita_na_triagem_nao_oferece_desfazer(string $action): void
    {
        $pending = $this->ticket(TicketStatus::PENDENTE);

        $screen = $this->act($action, $pending);

        $screen->assertDispatched('toast-show', fn (string $event, array $params): bool => ! isset($params['action']))
            ->assertSet('lastUndoableEventId', null);
    }

    /** @param  Testable<Inbox>  $screen
     * @return Testable<Inbox>
     */
    private function late(Testable $screen, int $eventId): Testable
    {
        $this->travel(11)->seconds();

        return $screen->call('undo', $eventId);
    }

    /** @return Testable<Inbox> */
    private function otherSession(): Testable
    {
        $other = User::factory()->create(['role' => UserRole::SUPERVISOR]);

        return Livewire::actingAs($other)->test(Inbox::class);
    }
}
