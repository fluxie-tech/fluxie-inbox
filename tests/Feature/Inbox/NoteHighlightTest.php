<?php

namespace Tests\Feature\Inbox;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Inbox;
use App\Livewire\Inbox\Transcript;
use App\Models\Channel;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\MountsTranscriptPage;
use Tests\TestCase;

class NoteHighlightTest extends TestCase
{
    use MountsTranscriptPage;
    use RefreshDatabase;

    /** @return array{0: User, 1: Ticket} */
    private function mine(): array
    {
        $me = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $ticket = Ticket::factory()->create(['channel_id' => Channel::factory()->create()->id, 'status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $me->id]);

        return [$me, $ticket];
    }

    public function test_nota_nova_de_colega_chega_com_destaque_e_a_propria_nao(): void
    {
        [$me, $ticket] = $this->mine();
        $old = TicketNote::factory()->for($ticket)->create(['user_id' => User::factory()->create()->id]);

        // A base do destaque é a do casco ao abrir: o maior id de nota que já existia.
        $component = $this->transcriptPage($me, $ticket, ['highlightNotesAfter' => $old->id])
            ->assertDontSeeHtml('data-new-note');

        $colleague = TicketNote::factory()->for($ticket)->create(['user_id' => User::factory()->create()->id]);
        $own = TicketNote::factory()->for($ticket)->create(['user_id' => $me->id]);

        $component->dispatch('transcript-page.'.$ticket->id.'.1')
            ->assertSeeHtml('data-new-note="'.$colleague->id.'"')
            ->assertDontSeeHtml('data-new-note="'.$own->id.'"')
            ->assertDontSeeHtml('data-new-note="'.$old->id.'"');

        // Outro render dentro da janela (tique de entrega, reconexão) mantém a marca: a animação não corta.
        $component->call('$refresh')->assertSeeHtml('data-new-note="'.$colleague->id.'"');

        // Passada a janela, a marca some.
        $this->travel(10)->seconds();
        $component->call('$refresh')->assertDontSeeHtml('data-new-note');
    }

    public function test_segunda_nota_de_colega_tambem_e_marcada(): void
    {
        [$me, $ticket] = $this->mine();
        $component = $this->transcriptPage($me, $ticket);

        $first = TicketNote::factory()->for($ticket)->create(['user_id' => User::factory()->create()->id]);
        $component->call('$refresh');
        $second = TicketNote::factory()->for($ticket)->create(['user_id' => User::factory()->create()->id]);

        $component->call('$refresh')
            ->assertSeeHtml('data-new-note="'.$first->id.'"')
            ->assertSeeHtml('data-new-note="'.$second->id.'"');
    }

    /** Nota de automação ou sistema (sem `user_id`) também "chegou": é marcada. */
    public function test_nota_sem_autor_tambem_chega_com_destaque(): void
    {
        [$me, $ticket] = $this->mine();
        $component = $this->transcriptPage($me, $ticket);

        $system = TicketNote::factory()->for($ticket)->create(['user_id' => null]);

        $component->call('$refresh')->assertSeeHtml('data-new-note="'.$system->id.'"');
    }

    public function test_conversa_aberta_depois_da_nota_nao_marca_nada(): void
    {
        [$me, $ticket] = $this->mine();
        TicketNote::factory()->for($ticket)->create(['user_id' => User::factory()->create()->id]);

        Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])
            ->assertDontSeeHtml('data-new-note');
    }

    public function test_trocar_de_conversa_nao_marca_nada(): void
    {
        [$me, $first] = $this->mine();
        $second = Ticket::factory()->create(['channel_id' => $first->channel_id, 'status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $me->id]);
        $inbox = Livewire::actingAs($me)->test(Inbox::class)->call('select', $first->id);

        TicketNote::factory()->for($second)->create(['user_id' => User::factory()->create()->id]);

        $inbox->call('select', $second->id)->assertDontSeeHtml('data-new-note');
    }
}
