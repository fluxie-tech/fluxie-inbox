<?php

namespace Tests\Feature\Livewire;

use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\TranscriptPage;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\User;
use App\Services\Inbox\TranscriptQuery;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/** Uma página da conversa montada direto: só o seu intervalo, só a viva anima e leva a âncora do envio. */
class TranscriptPageTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private Ticket $ticket;

    private CarbonImmutable $t;

    protected function setUp(): void
    {
        parent::setUp();

        $this->me = User::factory()->create(['role' => UserRole::ADMIN]);
        $this->ticket = Ticket::factory()->create(['channel_id' => Channel::factory()->create()->id, 'status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $this->me->id]);
        $this->t = CarbonImmutable::now()->startOfSecond()->subHour();
    }

    /** @param  array<string, mixed>  $attributes */
    private function msg(int $minutos, array $attributes = []): Message
    {
        return Message::factory()->for($this->ticket)->create(['sent_at' => $this->t->addMinutes($minutos), 'direction' => MessageDirection::IN, 'origin' => MessageOrigin::CONTATO, ...$attributes]);
    }

    /**
     * @param  array<string, mixed>  $props
     */
    private function page(?Message $from, ?Message $to, array $props = [], ?User $as = null): Testable
    {
        return Livewire::actingAs($as ?? $this->me)->test(TranscriptPage::class, [
            'ticketId' => $this->ticket->id,
            'pageId' => 1,
            'from' => $from === null ? null : TranscriptQuery::cursor($from),
            'to' => $to === null ? null : TranscriptQuery::cursor($to),
            ...$props,
        ]);
    }

    public function test_mostra_so_o_proprio_intervalo(): void
    {
        $m = [1 => $this->msg(1, ['body' => 'msg-um']), 2 => $this->msg(2, ['body' => 'msg-dois']), 3 => $this->msg(3, ['body' => 'msg-tres']), 4 => $this->msg(4, ['body' => 'msg-quatro']), 5 => $this->msg(5, ['body' => 'msg-cinco'])];
        TicketNote::factory()->for($this->ticket)->create(['body' => 'nota-fora', 'created_at' => $this->t->addMinutes(1)]);
        TicketNote::factory()->for($this->ticket)->create(['body' => 'nota-dentro', 'created_at' => $this->t->addMinutes(2)->addSeconds(30)]);

        $this->page($m[2], $m[4], ['oldest' => false])
            ->assertSee('msg-dois')->assertSee('msg-tres')->assertSee('nota-dentro')
            ->assertDontSee('msg-um')->assertDontSee('msg-quatro')->assertDontSee('msg-cinco')->assertDontSee('nota-fora');
    }

    public function test_so_a_viva_leva_a_ancora_do_envio(): void
    {
        $a = $this->msg(1);
        $b = $this->msg(2);
        $c = $this->msg(3);

        $this->page($c, null)->assertSeeHtml('data-newest-message-id="'.$c->id.'"');
        $this->page($a, $c)->assertDontSeeHtml('data-newest-message-id');
        $this->page($b, null, ['anchorFloor' => $c->id + 100])->assertSeeHtml('data-newest-message-id="'.($c->id + 100).'"');

        $vazia = Ticket::factory()->create(['channel_id' => $this->ticket->channel_id, 'status' => TicketStatus::EM_ATENDIMENTO, 'assigned_user_id' => $this->me->id]);
        Livewire::actingAs($this->me)->test(TranscriptPage::class, ['ticketId' => $vazia->id, 'pageId' => 1, 'from' => null, 'to' => null])
            ->assertSeeHtml('data-newest-message-id=""');
    }

    public function test_pagina_mais_antiga_abre_com_dia_e_autor_e_a_de_baixo_continua(): void
    {
        $lead = $this->msg(1, ['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $this->me->id]);
        $from = $this->msg(2, ['direction' => MessageDirection::OUT, 'origin' => MessageOrigin::PAINEL, 'author_user_id' => $this->me->id]);
        $this->assertNotNull($lead);

        $this->page($from, null, ['oldest' => true])->assertSeeHtml('day-separator')->assertSeeHtml('author-line')->assertDontSeeHtml('data-continues');

        $continua = $this->page($from, null, ['oldest' => false])->assertSeeHtml('data-continues')->assertDontSeeHtml('day-separator');
        $this->assertStringNotContainsString('author-line', $continua->html());
    }

    public function test_pagina_mais_antiga_nao_consulta_o_lead(): void
    {
        $this->msg(1);
        $from = $this->msg(2);

        $consultas = function (bool $oldest) use ($from): int {
            $t = $this->page($from, null, ['oldest' => $oldest]);
            DB::flushQueryLog();
            DB::enableQueryLog();
            $t->call('$refresh');

            return count(DB::getQueryLog());
        };

        // Com lead são duas consultas a mais (a mensagem e a nota anteriores); a mais antiga carregada descarta o lead, então não as faz.
        $this->assertSame($consultas(false) - 2, $consultas(true));
    }

    public function test_primeira_linha_com_lead_mantem_o_espacamento(): void
    {
        $this->msg(1);
        $from = $this->msg(2);

        // `msg-row--first` zera a margem de cima; com lead a primeira bolha tem a margem de linha do meio.
        $this->page($from, null, ['oldest' => false])->assertDontSeeHtml('msg-row--first')->assertSeeHtml('msg-row');
    }

    public function test_sem_lead_a_primeira_linha_fica_sem_folga_mesmo_nao_sendo_a_mais_antiga(): void
    {
        $from = $this->msg(1);

        // `oldest` falso e nada antes de `from` (o lead é nulo): o separador de dia é a primeira linha da conversa, sem a folga de cima.
        $this->page($from, null, ['oldest' => false])->assertSeeHtml('day-separator')->assertDontSeeHtml('text-ink-2 mt-2');
    }

    public function test_citada_fora_da_pagina_tem_ancora(): void
    {
        $original = $this->msg(1, ['wa_message_id' => 'ORIG']);
        $from = $this->msg(2, ['quoted_wa_message_id' => 'ORIG', 'quoted_snapshot' => ['author' => 'Maria', 'type' => 'text', 'excerpt' => 'antiga']]);

        $this->page($from, null, ['oldest' => false])->assertSeeHtml('data-quote-target="'.$original->id.'"');
    }

    public function test_so_a_viva_anima_a_mensagem_nova(): void
    {
        $a = $this->msg(1);
        $limite = $this->msg(5);
        $selada = $this->page($a, $limite, ['oldest' => true]);
        $viva = $this->page($limite, null, ['oldest' => false]);

        // Uma mensagem cai dentro do intervalo da selada (id maior que tudo) e outra na viva: só a da viva anima.
        $dentro = $this->msg(3);
        $nova = $this->msg(10);
        $selada->dispatch('transcript-page.'.$this->ticket->id.'.1')->assertSee($dentro->body)->assertDontSeeHtml('wire:transition');
        $viva->dispatch('transcript-page.'.$this->ticket->id.'.1')->assertSeeHtml('wire:transition="message-'.$nova->id.'"');
    }

    public function test_apagar_nota_adicionar_e_conversar_funcionam_na_pagina(): void
    {
        $nota = TicketNote::factory()->for($this->ticket)->create(['user_id' => $this->me->id]);
        $cartao = $this->msg(1, ['type' => 'contact', 'body' => 'Contato: Maria Souza (+55 16 99999-0001)', 'wa_message_id' => 'W1']);
        $from = $this->msg(2);

        $outro = User::factory()->create(['role' => UserRole::ADMIN]);
        $this->page($cartao, null, ['oldest' => false], $outro)->call('deleteNote', $nota->id)->assertForbidden();
        $this->assertNotNull(TicketNote::query()->find($nota->id));

        $pagina = $this->page($cartao, null, ['oldest' => false]);
        $pagina->call('deleteNote', $nota->id);
        $this->assertNull(TicketNote::query()->find($nota->id));

        $pagina->call('addContact', $cartao->id, 0);
        $contato = Contact::query()->where('wa_id', '5516999990001@c.us')->firstOrFail();
        $pagina->call('chatWith', $cartao->id, 0)->assertDispatched('start-conversation', contactId: $contato->id);
        $this->assertNotNull($from);
    }

    public function test_autor_que_nao_le_mais_o_ticket_nao_apaga_a_nota(): void
    {
        $setor = Sector::factory()->create();
        $autor = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $autor->sectors()->attach($setor);
        $this->ticket->update(['assigned_user_id' => $autor->id, 'sector_id' => $setor->id]);
        $nota = TicketNote::factory()->for($this->ticket)->create(['user_id' => $autor->id]);

        // Transferido para um setor que o autor não cobre e sem ele como responsável: ele já não lê o ticket.
        $this->ticket->update(['assigned_user_id' => $this->me->id, 'sector_id' => Sector::factory()->create()->id]);

        $this->page(null, null, ['oldest' => false], $autor)->call('deleteNote', $nota->id)->assertNotDispatched('toast-show');

        $this->assertNotNull(TicketNote::query()->find($nota->id));
    }

    public function test_usuario_sem_permissao_recebe_pagina_vazia(): void
    {
        $this->msg(1, ['body' => 'segredo']);
        TicketNote::factory()->for($this->ticket)->create(['body' => 'nota-secreta']);
        $this->ticket->update(['sector_id' => Sector::factory()->create()->id]);
        $agente = User::factory()->create(['role' => UserRole::ATENDENTE]);

        $this->page(null, null, ['oldest' => true], $agente)->assertDontSee('segredo')->assertDontSee('nota-secreta');
    }

    public function test_usuario_sem_leitura_nao_cadastra_o_contato_do_cartao(): void
    {
        $cartao = $this->msg(1, ['type' => 'contact', 'body' => 'Contato: Maria Souza (+55 16 99999-0001)', 'wa_message_id' => 'W1']);
        $agente = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $pagina = $this->page(null, null, ['oldest' => true], $agente);
        $this->ticket->update(['sector_id' => Sector::factory()->create()->id]);

        $pagina->call('addContact', $cartao->id, 0)->call('chatWith', $cartao->id, 0)->assertNotDispatched('start-conversation');

        $this->assertNull(Contact::query()->where('wa_id', '5516999990001@c.us')->first());
    }

    public function test_cursor_sem_as_chaves_de_snapshot_antigo_da_pagina_vazia(): void
    {
        $this->msg(1, ['body' => 'segredo']);

        $this->page(null, null, ['from' => ['sent_at' => $this->t->format('Y-m-d H:i:s')], 'oldest' => false])->assertOk()->assertDontSee('segredo');
        $this->page(null, null, ['to' => [], 'oldest' => false])->assertOk()->assertDontSee('segredo');
    }
}
