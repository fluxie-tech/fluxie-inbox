<?php

namespace Tests\Feature\Inbox;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class QueuePresenceMarkupTest extends TestCase
{
    use RefreshDatabase;

    public function test_cada_pessoa_do_transferir_leva_o_marcador_de_online(): void
    {
        $sector = Sector::factory()->create();
        $agent = User::factory()->create(['role' => UserRole::SUPERVISOR]);
        $colleague = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $sector->users()->attach([$agent->id, $colleague->id]);
        $ticket = Ticket::factory()
            ->for(Contact::factory()->create())
            ->for(Channel::factory()->connected()->create())
            ->create(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $agent->id, 'sector_id' => $sector->id]);

        Livewire::actingAs($agent)->test(Inbox::class)->call('select', $ticket->id)->call('openPanel', 'transfer')
            ->assertSeeHtml('data-online-user="'.$colleague->id.'"');
    }

    public function test_card_da_fila_nao_assina_canal_de_presenca(): void
    {
        $agent = User::factory()->create(['role' => UserRole::SUPERVISOR]);
        $channel = Channel::factory()->connected()->create();
        $open = Ticket::factory()->for(Contact::factory()->create())->for($channel)->create(['status' => TicketStatus::AGUARDANDO]);
        Ticket::factory()->for(Contact::factory()->create())->for($channel)->create(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $agent->id]);

        $screen = Livewire::actingAs($agent)->test(Inbox::class);
        $this->assertSame(0, substr_count($screen->html(), 'data-presence-viewers='));

        $screen->call('select', $open->id);
        $this->assertSame(1, substr_count($screen->html(), 'data-presence-viewers="'.$open->id.'"'));
        $this->assertSame(1, substr_count($screen->html(), 'data-presence-viewers='));
    }

    public function test_o_modulo_de_presenca_da_equipe_entra_uma_vez_pelo_app_js(): void
    {
        $app = file_get_contents(resource_path('js/app.js'));

        $this->assertSame(1, substr_count($app, "import './team-presence';"));
        $this->assertFileExists(resource_path('js/team-presence.js'));
    }
}
