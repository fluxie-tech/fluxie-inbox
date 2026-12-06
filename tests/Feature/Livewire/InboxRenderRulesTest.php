<?php

namespace Tests\Feature\Livewire;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Inbox;
use App\Livewire\Inbox\Queue;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/** Quando a conversa (`Inbox`) se redesenha: só com evento dela; o resto é da Fila. */
class InboxRenderRulesTest extends TestCase
{
    use RefreshDatabase;

    private const TICKET_UPDATED = 'echo-private:inbox,.ticket.updated';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => UserRole::ADMIN]);
    }

    /** @param  array<string, mixed>  $override */
    private function ticket(array $override = []): Ticket
    {
        return Ticket::factory()->create(array_replace([
            'channel_id' => Channel::query()->firstOrCreate(['waha_session' => 'main'], ['name' => 'WhatsApp'])->id,
            'contact_id' => Contact::factory()->create()->id,
            'status' => TicketStatus::AGUARDANDO,
            'waiting_since' => now()->subMinutes(5),
        ], $override));
    }

    private function screen(?Ticket $open = null): Testable
    {
        $screen = Livewire::actingAs($this->admin)->test(Inbox::class);

        return $open === null ? $screen : $screen->call('select', $open->id);
    }

    public function test_ticket_updated_do_aberto_redesenha(): void
    {
        $open = $this->ticket();
        $screen = $this->screen($open);

        $screen->dispatch(self::TICKET_UPDATED, ['ticket_id' => $open->id]);

        $this->assertArrayHasKey('html', $screen->effects);
    }

    public function test_ticket_updated_de_outro_nao_redesenha(): void
    {
        $screen = $this->screen($this->ticket());

        $screen->dispatch(self::TICKET_UPDATED, ['ticket_id' => $this->ticket()->id]);

        $this->assertArrayNotHasKey('html', $screen->effects);
    }

    public function test_ticket_updated_com_id_invalido_nao_redesenha(): void
    {
        $screen = $this->screen($this->ticket());

        $screen->dispatch(self::TICKET_UPDATED, ['ticket_id' => 'abc']);

        $this->assertArrayNotHasKey('html', $screen->effects);
    }

    public function test_ticket_updated_com_id_em_texto_do_aberto_redesenha(): void
    {
        $open = $this->ticket();
        $screen = $this->screen($open);

        $screen->dispatch(self::TICKET_UPDATED, ['ticket_id' => (string) $open->id]);

        $this->assertArrayHasKey('html', $screen->effects);
    }

    public function test_sem_ticket_aberto_o_resumo_acompanha_o_evento(): void
    {
        $screen = $this->screen();
        $this->ticket();

        $screen->dispatch(self::TICKET_UPDATED, ['ticket_id' => $this->ticket()->id]);

        $this->assertArrayHasKey('html', $screen->effects);
        $this->assertMatchesRegularExpression('/data-testid="summary-waiting"[^>]*>\s*2\s*</', $screen->html());
    }

    public function test_contato_do_ticket_aberto_redesenha(): void
    {
        $open = $this->ticket();
        $screen = $this->screen($open);

        $screen->dispatch('echo-private:inbox,.contact.updated', ['contact_id' => $open->contact_id]);

        $this->assertArrayHasKey('html', $screen->effects);
    }

    public function test_contato_de_outro_ticket_nao_redesenha(): void
    {
        $screen = $this->screen($this->ticket());

        $screen->dispatch('echo-private:inbox,.contact.updated', ['contact_id' => $this->ticket()->contact_id]);

        $this->assertArrayNotHasKey('html', $screen->effects);
    }

    /** `ticketId` é público (o cliente o escreve): o contato de um ticket que o usuário não lê não decide o redesenho. */
    public function test_contato_de_ticket_ilegivel_nao_redesenha(): void
    {
        $alheio = $this->ticket(['status' => TicketStatus::AGUARDANDO, 'assigned_user_id' => null, 'sector_id' => null]);
        $screen = Livewire::actingAs(User::factory()->create(['role' => UserRole::ATENDENTE]))->test(Inbox::class)->call('select', $alheio->id);
        $alheio->update(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $this->admin->id]);

        $screen->dispatch('echo-private:inbox,.contact.updated', ['contact_id' => $alheio->contact_id]);

        $this->assertArrayNotHasKey('html', $screen->effects);
    }

    public function test_contato_com_id_invalido_nao_redesenha(): void
    {
        $screen = $this->screen($this->ticket());

        $screen->dispatch('echo-private:inbox,.contact.updated', ['contact_id' => 'abc']);

        $this->assertArrayNotHasKey('html', $screen->effects);
    }

    public function test_contato_sem_ticket_aberto_nao_redesenha_nem_consulta_tickets(): void
    {
        $contactId = $this->ticket()->contact_id;
        $screen = $this->screen();

        DB::enableQueryLog();
        $screen->dispatch('echo-private:inbox,.contact.updated', ['contact_id' => $contactId]);
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        $this->assertArrayNotHasKey('html', $screen->effects);
        $this->assertSame([], array_values(array_filter($queries, fn (string $sql): bool => str_contains($sql, '"tickets"'))));
    }

    public function test_status_do_canal_redesenha(): void
    {
        $screen = $this->screen($this->ticket());

        $screen->dispatch('echo-private:inbox,.channel.status');

        $this->assertArrayHasKey('html', $screen->effects);
    }

    public function test_tags_changed_redesenha(): void
    {
        $screen = $this->screen($this->ticket());

        $screen->dispatch('tags-changed');

        $this->assertArrayHasKey('html', $screen->effects);
    }

    public function test_ouvintes_da_conversa(): void
    {
        $listeners = $this->screen()->effects['listeners'];

        $this->assertNotContains('echo-private:inbox,.message.created', $listeners);
        $this->assertNotContains('queue-density-changed', $listeners);
        $this->assertNotContains('echo-private:inbox,.tags.changed', $listeners);
        foreach ([self::TICKET_UPDATED, 'echo-private:inbox,.channel.status', 'echo-private:inbox,.contact.updated', 'realtime-reconnected', 'contact-saved', 'tags-changed'] as $event) {
            $this->assertContains($event, $listeners);
        }
    }

    public function test_fila_tem_a_densidade_e_o_estado_do_canal(): void
    {
        $listeners = Livewire::actingAs($this->admin)->test(Queue::class)->effects['listeners'];

        $this->assertContains('queue-density-changed', $listeners);
        $this->assertContains('echo-private:inbox,.channel.status', $listeners);
    }
}
