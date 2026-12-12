<?php

namespace Tests\Feature\Livewire;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Transcript;
use App\Models\Channel;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\MountsTranscriptPage;
use Tests\TestCase;

class InboxNotesTranscriptTest extends TestCase
{
    use MountsTranscriptPage;
    use RefreshDatabase;

    /** @return array{0: User, 1: Ticket} */
    private function mine(): array
    {
        $me = User::factory()->create(['role' => UserRole::ATENDENTE, 'name' => 'Ana Atendente']);
        $ticket = Ticket::factory()->create(['channel_id' => Channel::factory()->create()->id, 'status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $me->id]);

        return [$me, $ticket];
    }

    public function test_conversa_sem_linha_alguma_mostra_o_estado_vazio(): void
    {
        [$me, $ticket] = $this->mine();

        Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])
            ->assertSee('Nenhuma mensagem neste atendimento ainda.');
    }

    public function test_evento_de_sistema_sozinho_nao_tira_o_estado_vazio(): void
    {
        [$me, $ticket] = $this->mine();
        $this->ticketEvent($ticket, 'claimed', now(), $me);

        Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])
            ->assertSee('Nenhuma mensagem neste atendimento ainda.');
    }

    public function test_estado_vazio_some_quando_chega_a_primeira_mensagem(): void
    {
        [$me, $ticket] = $this->mine();

        $component = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])
            ->assertSee('Nenhuma mensagem neste atendimento ainda.');

        Message::factory()->for($ticket)->create(['body' => 'chegou']);

        // O casco só tira o estado vazio; a bolha aparece na página, que ele avisa.
        $component->dispatch('transcript-refresh')

            ->assertDontSee('Nenhuma mensagem neste atendimento ainda.');
        $this->transcriptPage($me, $ticket)->assertSee('chegou');
    }

    public function test_conversa_com_so_uma_nota_ou_com_mensagem_nao_mostra_o_estado_vazio(): void
    {
        [$me, $ticket] = $this->mine();
        TicketNote::factory()->for($ticket)->create(['user_id' => $me->id, 'body' => 'so a equipe']);

        Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])
            ->assertDontSee('Nenhuma mensagem neste atendimento ainda.');

        Message::factory()->for($ticket)->create(['body' => 'oi']);

        Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])
            ->assertDontSee('Nenhuma mensagem neste atendimento ainda.');
    }

    public function test_cartao_da_nota_mostra_rotulo_autor_e_hora_sem_tiques(): void
    {
        [$me, $ticket] = $this->mine();
        TicketNote::factory()->for($ticket)->create(['user_id' => $me->id, 'body' => 'so a equipe']);

        Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])
            ->assertSee('Nota privada')
            ->assertSee('Ana Atendente')
            ->assertSee('so a equipe');
    }

    public function test_nota_do_bot_mostra_o_rotulo_da_origem_e_ninguem_a_apaga(): void
    {
        [$me, $ticket] = $this->mine();
        $note = TicketNote::factory()->for($ticket)->bot()->create(['body' => 'CNPJ coletado']);

        Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])
            ->assertSee('Nota privada · Automação')
            ->assertSee('CNPJ coletado')
            ->assertDontSee('Usuário removido');

        $this->transcriptPage($me, $ticket)->call('deleteNote', $note->id)->assertForbidden();
    }
}
