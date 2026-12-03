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

    public function test_cada_card_da_fila_leva_o_marcador_de_quem_esta_vendo(): void
    {
        $agent = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $ticket = Ticket::factory()
            ->for(Contact::factory()->create())
            ->for(Channel::factory()->connected()->create())
            ->create(['status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $agent->id]);

        Livewire::actingAs($agent)->test(Inbox::class)->assertSeeHtml('data-presence-viewers="'.$ticket->id.'"');
    }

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

    public function test_card_pendente_ou_encerrado_nao_assina_o_canal_de_presenca(): void
    {
        $agent = User::factory()->create(['role' => UserRole::SUPERVISOR]);
        $channel = Channel::factory()->connected()->create();
        $pending = Ticket::factory()->for(Contact::factory()->create())->for($channel)->create(['status' => TicketStatus::PENDENTE]);
        $open = Ticket::factory()->for(Contact::factory()->create())->for($channel)->create(['status' => TicketStatus::AGUARDANDO]);

        Livewire::actingAs($agent)->test(Inbox::class)
            ->assertSeeHtml('data-presence-viewers="'.$open->id.'"')
            ->assertDontSeeHtml('data-presence-viewers="'.$pending->id.'"');
    }

    public function test_o_modulo_de_presenca_da_equipe_entra_uma_vez_pelo_app_js(): void
    {
        $app = file_get_contents(resource_path('js/app.js'));

        $this->assertSame(1, substr_count($app, "import './team-presence';"));
        $this->assertFileExists(resource_path('js/team-presence.js'));
    }
}
