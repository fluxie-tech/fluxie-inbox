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
use PHPUnit\Framework\Attributes\TestWith;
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

    public function test_conversa_minha_leva_o_texto_aparado_ao_campo_e_avisa_uma_vez_so(): void
    {
        $ticket = $this->mine();
        ConversationHandoff::flashExisting($this->me, $ticket, $this->contact, '  Posso falar agora?  ');

        $this->assertSame([
            'notice' => 'Já existe uma conversa aberta com Maria Souza (de '.$this->me->name.'). Sua mensagem está no campo de resposta.',
            'draft' => 'Posso falar agora?',
        ], ConversationHandoff::pull($this->me, $ticket));
        $this->assertSame(['notice' => null, 'draft' => null], ConversationHandoff::pull($this->me, $ticket));
    }

    /** O clique em "Iniciar conversa" também manda o `POST /atividade`, que pode regravar a sessão depois do envio. */
    public function test_requisicao_paralela_que_regrava_a_sessao_nao_apaga_o_texto(): void
    {
        $ticket = $this->mine();
        ConversationHandoff::flashExisting($this->me, $ticket, $this->contact, 'Posso falar agora?');

        session()->flush();

        $this->assertSame('Posso falar agora?', ConversationHandoff::pull($this->me, $ticket)['draft']);
    }

    public function test_o_recado_e_so_de_quem_digitou_e_so_daquele_ticket(): void
    {
        $ticket = $this->mine();
        ConversationHandoff::flashExisting($this->me, $ticket, $this->contact, 'Posso falar agora?');

        $this->assertNull(ConversationHandoff::pull(User::factory()->admin()->create(), $ticket)['notice']);
        $this->assertNull(ConversationHandoff::pull($this->me, Ticket::factory()->create(['channel_id' => $ticket->channel_id]))['notice']);
        $this->assertNotNull(ConversationHandoff::pull($this->me, $ticket)['notice']);
    }

    #[TestWith([59, true])]
    #[TestWith([60, false])]
    public function test_o_recado_vale_um_minuto(int $seconds, bool $there): void
    {
        config(['cache.default' => 'array']); // no Redis do CI o prazo corre no relógio de verdade
        $this->freezeSecond();
        $ticket = $this->mine();
        ConversationHandoff::flashExisting($this->me, $ticket, $this->contact, 'Posso falar agora?');

        $this->travel($seconds)->seconds();

        $this->assertSame($there, ConversationHandoff::pull($this->me, $ticket)['notice'] !== null);
    }

    public function test_texto_so_de_espacos_nao_vira_rascunho_nem_promessa(): void
    {
        $ticket = $this->mine();
        ConversationHandoff::flashExisting($this->me, $ticket, $this->contact, "  \n ");

        $this->assertSame(
            ['notice' => 'Já existe uma conversa aberta com Maria Souza (de '.$this->me->name.').', 'draft' => null],
            ConversationHandoff::pull($this->me, $ticket),
        );
    }

    public function test_conversa_de_colega_avisa_o_dono_e_nao_leva_o_texto(): void
    {
        $ticket = $this->ticket('Carlos Dias');
        ConversationHandoff::flashExisting($this->me, $ticket, $this->contact, 'Posso falar agora?');

        $this->assertSame(
            ['notice' => 'Já existe uma conversa aberta com Maria Souza (de Carlos Dias).', 'draft' => null],
            ConversationHandoff::pull($this->me, $ticket),
        );
    }

    public function test_conversa_sem_responsavel_diz_que_e_da_fila(): void
    {
        $ticket = $this->ticket(null);
        ConversationHandoff::flashExisting($this->me, $ticket, $this->contact, '');

        $this->assertSame('Já existe uma conversa aberta com Maria Souza (de a fila).', ConversationHandoff::pull($this->me, $ticket)['notice']);
    }

    public function test_aviso_de_bloqueio_usa_o_primeiro_nome_sem_espacos_na_frente(): void
    {
        $this->assertSame(
            'Conversa de Carlos. Assuma antes de responder. Sua mensagem não foi enviada e continua aqui.',
            ConversationHandoff::blocked($this->ticket('  Carlos Dias'), true),
        );
    }

    /** O ticket passou a um colega entre o envio e a abertura da conversa. */
    public function test_pull_nao_entrega_o_rascunho_a_quem_nao_pode_mais_responder(): void
    {
        $ticket = $this->mine();
        ConversationHandoff::flashExisting($this->me, $ticket, $this->contact, 'Posso falar agora?');
        $ticket->update(['assigned_user_id' => User::factory()->create()->id]);

        $recado = ConversationHandoff::pull($this->me, $ticket);

        $this->assertNotNull($recado['notice']);
        $this->assertNull($recado['draft']);
    }
}
