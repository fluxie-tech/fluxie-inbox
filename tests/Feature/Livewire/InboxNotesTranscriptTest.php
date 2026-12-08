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
            ->assertSeeHtml('data-empty-state')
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
            ->assertDispatched('transcript-page.'.$ticket->id.'.1')
            ->assertDontSee('Nenhuma mensagem neste atendimento ainda.');
        $this->transcriptPage($me, $ticket)->assertSee('chegou');
    }

    /** Classe do elemento raiz do componente (o primeiro div do HTML). */
    private function rootClass(string $html): string
    {
        preg_match('/^\s*<div[^>]*?(?:\sclass="([^"]*)")?\s*>/', $html, $m);

        return $m[1] ?? '';
    }

    public function test_o_vazio_se_centra_so_na_raiz_do_transcript_e_o_involucro_nao_repete(): void
    {
        [$me, $ticket] = $this->mine();

        $component = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])
            ->assertSeeHtml('flex flex-1 flex-col justify-center');

        // O invólucro do componente só some do caminho (`contents`): quem centra e ocupa a altura é a raiz do transcript.
        $html = $component->html();
        $this->assertSame(1, substr_count($html, 'flex-1 flex-col'));
        $this->assertStringNotContainsString('has-[[data-empty-state]]', $html);
        $this->assertSame('contents', $this->rootClass($html));

        Message::factory()->for($ticket)->create(['body' => 'chegou']);

        // Com a primeira mensagem o casco redesenha a raiz e não sobra classe de centro nem de invólucro.
        $component->dispatch('transcript-refresh');
        $html = $component->html();
        $this->assertStringNotContainsString('flex-1 flex-col justify-center', $html);
        $this->assertStringNotContainsString('flex-1 flex-col', $html);
        $this->assertSame('', $this->rootClass($html));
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

    public function test_nota_aparece_entre_as_mensagens_na_ordem_do_horario(): void
    {
        [$me, $ticket] = $this->mine();
        Message::factory()->for($ticket)->create(['body' => 'primeira mensagem', 'sent_at' => now()->subMinutes(20)]);
        TicketNote::factory()->for($ticket)->create(['user_id' => $me->id, 'body' => 'nota do meio', 'created_at' => now()->subMinutes(10)]);
        Message::factory()->for($ticket)->create(['body' => 'ultima mensagem', 'sent_at' => now()->subMinutes(1)]);

        Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])
            ->assertSeeInOrder(['primeira mensagem', 'nota do meio', 'ultima mensagem']);
    }

    public function test_cartao_da_nota_mostra_rotulo_autor_e_hora_sem_tiques(): void
    {
        [$me, $ticket] = $this->mine();
        TicketNote::factory()->for($ticket)->create(['user_id' => $me->id, 'body' => 'so a equipe']);

        $html = Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])
            ->assertSeeHtml('data-testid="note-card"')
            ->assertSee('Nota interna')
            ->assertSee('Ana Atendente')
            ->assertSee('so a equipe')
            ->assertDontSeeHtml('data-testid="message-time"')
            ->html();

        $this->assertStringContainsString('border-warn-line', $html);
    }

    public function test_nota_do_bot_mostra_o_rotulo_da_origem_e_nao_tem_apagar(): void
    {
        [$me, $ticket] = $this->mine();
        TicketNote::factory()->for($ticket)->bot()->create(['body' => 'CNPJ coletado']);

        Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])
            ->assertSee('Nota interna · Automação')
            ->assertSee('CNPJ coletado')
            ->assertDontSee('Usuário removido')
            ->assertDontSeeHtml('deleteNote(');
    }

    public function test_apagar_so_aparece_para_o_autor(): void
    {
        [$me, $ticket] = $this->mine();
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        TicketNote::factory()->for($ticket)->create(['user_id' => $me->id]);

        Livewire::actingAs($me)->test(Transcript::class, ['ticketId' => $ticket->id])->assertSeeHtml('deleteNote(');
        Livewire::actingAs($admin)->test(Transcript::class, ['ticketId' => $ticket->id])->assertSee('Nota interna')->assertDontSeeHtml('deleteNote(');
    }

    public function test_partial_sem_notas_nao_mostra_cartao(): void
    {
        [$me, $ticket] = $this->mine();
        $message = Message::factory()->for($ticket)->create();

        $html = $this->renderTranscript(collect([$message->load(['reactions', 'edits', 'ticket.channel', 'contact'])]), $message->ticket_id);

        $this->assertStringNotContainsString('note-card', $html);
    }
}
