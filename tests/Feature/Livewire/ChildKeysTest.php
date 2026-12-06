<?php

namespace Tests\Feature\Livewire;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Contacts\Index as ContactsIndex;
use App\Livewire\History\Index as HistoryIndex;
use App\Livewire\Inbox\Inbox;
use App\Livewire\Settings\BusinessHoursPage;
use App\Livewire\Settings\Closing;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ChildKeysTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::ADMIN]);
    }

    private function ticket(string $protocol): Ticket
    {
        return Ticket::factory()->create([
            'channel_id' => Channel::query()->first()?->id ?? Channel::factory()->connected()->create()->id,
            'contact_id' => Contact::factory()->create()->id,
            'protocol' => $protocol,
            'status' => TicketStatus::AGUARDANDO,
        ]);
    }

    public function test_nova_conversa_tem_chave_fixa_no_inbox_e_nao_remonta_ao_trocar_de_ticket(): void
    {
        $a = $this->ticket('2026-000901');
        $b = $this->ticket('2026-000902');

        $screen = Livewire::actingAs($this->admin())->test(Inbox::class);
        $first = $screen->snapshot['memo']['children']['new-conversation'][1] ?? null;
        $this->assertNotNull($first);

        $screen->call('select', $a->id)->call('select', $b->id);

        $this->assertSame($first, $screen->snapshot['memo']['children']['new-conversation'][1]);
    }

    public function test_nova_conversa_tem_chave_fixa_em_contatos_e_no_historico(): void
    {
        foreach ([ContactsIndex::class, HistoryIndex::class] as $page) {
            $screen = Livewire::actingAs($this->admin())->test($page);

            $this->assertArrayHasKey('new-conversation', $screen->snapshot['memo']['children'], $page);
        }
    }

    public function test_feriados_e_encerramento_automatico_tem_chave_fixa(): void
    {
        $hours = Livewire::actingAs($this->admin())->test(BusinessHoursPage::class);
        $closing = Livewire::actingAs($this->admin())->test(Closing::class);

        $this->assertArrayHasKey('holidays', $hours->snapshot['memo']['children']);
        $this->assertArrayHasKey('auto-close', $closing->snapshot['memo']['children']);
    }
}
