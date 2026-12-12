<?php

namespace Tests\Feature\Components;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Contacts\ContactCard;
use App\Livewire\History\Index as History;
use App\Livewire\Reports\Index as Reports;
use App\Models\Channel;
use App\Models\CloseReason;
use App\Models\Contact;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** O selo único `x-status-badge` nos pontos onde o estado aparece (Inbox, Histórico, cartão do contato, Relatórios). */
class StatusBadgeScreensTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::ADMIN]);
    }

    private function ticket(TicketStatus $status, array $override = []): Ticket
    {
        return Ticket::factory()->create(array_replace([
            'channel_id' => (Channel::query()->first() ?? Channel::factory()->create())->id,
            'contact_id' => Contact::factory()->create()->id,
            'status' => $status,
            'closed_at' => $status === TicketStatus::ENCERRADO ? now() : null,
        ], $override));
    }

    public function test_historico_mostra_o_desfecho_na_lista_e_no_cabecalho(): void
    {
        $ticket = $this->ticket(TicketStatus::ENCERRADO, ['close_reason_id' => CloseReason::query()->where('name', 'Resolvido')->value('id')]);

        $html = Livewire::actingAs($this->admin())->test(History::class)->call('select', $ticket->id)->html();

        $this->assertGreaterThanOrEqual(2, substr_count(strip_tags($html), 'Resolvido'), 'lista e barra de encerramento');
    }

    public function test_cartao_do_contato_mostra_o_status_dos_anteriores(): void
    {
        $current = $this->ticket(TicketStatus::EM_ATENDIMENTO);
        // O banco só permite um ticket aberto por contato e canal: o anterior é um encerrado com desfecho.
        $this->ticket(TicketStatus::ENCERRADO, ['contact_id' => $current->contact_id, 'close_reason_id' => CloseReason::query()->where('name', 'Resolvido')->value('id')]);

        Livewire::actingAs($this->admin())->test(ContactCard::class, ['contactId' => $current->contact_id, 'compact' => true, 'currentTicketId' => $current->id])
            ->assertSeeText('Encerrado')
            ->assertSeeText('Resolvido');
    }

    public function test_relatorio_mostra_a_situacao_do_sla_de_cada_ticket(): void
    {
        $this->ticket(TicketStatus::EM_ATENDIMENTO, ['waiting_since' => now()->subHours(2), 'sla_warn_at' => now()->subMinutes(90), 'sla_due_at' => now()->subMinute()]);
        $this->ticket(TicketStatus::EM_ATENDIMENTO, ['waiting_since' => now()->subHours(2), 'sla_warn_at' => now()->subMinutes(5), 'sla_due_at' => now()->addMinutes(20)]);

        Livewire::actingAs(User::factory()->create(['role' => UserRole::SUPERVISOR]))->test(Reports::class)
            ->assertSeeText('SLA estourado')
            ->assertSeeText('Perto de estourar');
    }
}
