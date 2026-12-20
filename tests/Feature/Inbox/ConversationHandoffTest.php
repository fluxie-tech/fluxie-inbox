<?php

namespace Tests\Feature\Inbox;

use App\Enums\TicketStatus;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\ConversationHandoff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConversationHandoffTest extends TestCase
{
    use RefreshDatabase;

    private Sector $sector;

    private Contact $contact;

    private User $me;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sector = Sector::factory()->create();
        $this->contact = Contact::factory()->create(['name' => 'Maria Souza']);
        $this->me = User::factory()->create();
        $this->me->sectors()->attach($this->sector);
    }

    /** O ticket aberto do contato: sem responsável (fila) ou de um colega com o nome dado. */
    private function ticket(?string $assigneeName): Ticket
    {
        $assignee = $assigneeName === null ? null : User::factory()->create(['name' => $assigneeName]);
        $assignee?->sectors()->attach($this->sector);

        return Ticket::factory()->create([
            'contact_id' => $this->contact->id,
            'channel_id' => Channel::factory()->connected()->create()->id,
            'sector_id' => $this->sector->id,
            'status' => $assignee === null ? TicketStatus::AGUARDANDO : TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $assignee?->id,
        ])->load('assignee');
    }

    private function mine(): Ticket
    {
        return Ticket::factory()->create([
            'contact_id' => $this->contact->id,
            'channel_id' => Channel::factory()->connected()->create()->id,
            'sector_id' => $this->sector->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $this->me->id,
        ])->load('assignee');
    }

    public function test_conversa_minha_leva_o_texto_aparado_ao_campo_e_avisa(): void
    {
        ConversationHandoff::flashExisting($this->me, $this->mine(), $this->contact, '  Posso falar agora?  ');

        $this->assertSame('Já existe uma conversa aberta com Maria Souza (de '.$this->me->name.'). Sua mensagem está no campo de resposta.', session('inbox-notice'));
        $this->assertSame('Posso falar agora?', session('inbox-draft'));
    }

    public function test_texto_so_de_espacos_nao_vira_rascunho_nem_promessa(): void
    {
        ConversationHandoff::flashExisting($this->me, $this->mine(), $this->contact, "  \n ");

        $this->assertSame('Já existe uma conversa aberta com Maria Souza (de '.$this->me->name.').', session('inbox-notice'));
        $this->assertNull(session('inbox-draft'));
    }

    public function test_conversa_de_colega_avisa_o_dono_e_nao_leva_o_texto(): void
    {
        ConversationHandoff::flashExisting($this->me, $this->ticket('Carlos Dias'), $this->contact, 'Posso falar agora?');

        $this->assertSame('Já existe uma conversa aberta com Maria Souza (de Carlos Dias).', session('inbox-notice'));
        $this->assertNull(session('inbox-draft'));
    }

    public function test_conversa_sem_responsavel_diz_que_e_da_fila(): void
    {
        ConversationHandoff::flashExisting($this->me, $this->ticket(null), $this->contact, '');

        $this->assertSame('Já existe uma conversa aberta com Maria Souza (de a fila).', session('inbox-notice'));
    }

    public function test_aviso_de_bloqueio_usa_o_primeiro_nome_sem_espacos_na_frente(): void
    {
        $this->assertSame(
            'Conversa de Carlos. Assuma antes de responder. Sua mensagem não foi enviada e continua aqui.',
            ConversationHandoff::blocked($this->ticket('  Carlos Dias'), true),
        );
    }

    public function test_pull_devolve_aviso_e_rascunho_uma_vez_so(): void
    {
        session()->flash('inbox-notice', 'Aviso');
        session()->flash('inbox-draft', 'Texto');
        $ticket = $this->mine();

        $this->assertSame(['notice' => 'Aviso', 'draft' => 'Texto'], ConversationHandoff::pull($this->me, $ticket));
        $this->assertSame(['notice' => null, 'draft' => null], ConversationHandoff::pull($this->me, $ticket));
    }

    public function test_pull_nao_entrega_o_rascunho_a_quem_nao_pode_responder(): void
    {
        session()->flash('inbox-notice', 'Aviso');
        session()->flash('inbox-draft', 'Texto');

        $this->assertSame(['notice' => 'Aviso', 'draft' => null], ConversationHandoff::pull($this->me, $this->ticket('Carlos Dias')));
    }
}
