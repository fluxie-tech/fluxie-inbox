<?php

namespace Tests\Feature\Livewire;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Inbox;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** O slider do player de áudio: o valor lido pelo leitor de tela. O visual é conferido no navegador. */
class AudioPlayerLayoutTest extends TestCase
{
    use RefreshDatabase;

    private function html(): string
    {
        $ticket = Ticket::factory()->for(Contact::factory()->create())->for(Channel::factory()->create())->create(['status' => TicketStatus::EM_ATENDIMENTO]);
        Message::factory()->for($ticket)->create(['type' => 'media', 'body' => '', 'media_ref' => 'a.ogg', 'media_mime' => 'audio/ogg']);

        return Livewire::actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->test(Inbox::class)->call('select', $ticket->id)->html();
    }

    /** Antes de o player preparar, o bind ainda não rodou: o valor estático evita um slider com texto vazio. */
    public function test_slider_tem_aria_valuetext_estatico(): void
    {
        $this->assertMatchesRegularExpression('/role="slider"[^>]*\saria-valuetext="0:00"/s', $this->html());
    }
}
