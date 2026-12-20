<?php

namespace Tests\Feature\Livewire;

use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\TicketStatus;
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
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

use function range;
use function substr_count;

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

        $this->me = User::factory()->admin()->create();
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
        $this->ticketEvent($this->ticket, 'claimed', $this->t->addMinutes(3), User::factory()->create(['name' => 'Ana Dentro']));
        $this->ticketEvent($this->ticket, 'closed', $this->t->addMinutes(1), User::factory()->create(['name' => 'Beto Fora']));

        $this->page($m[2], $m[4], ['oldest' => false])
            ->assertSee('msg-dois')->assertSee('msg-tres')->assertSee('nota-dentro')->assertSee('Ana Dentro assumiu')
            ->assertDontSee('msg-um')->assertDontSee('msg-quatro')->assertDontSee('msg-cinco')->assertDontSee('nota-fora')->assertDontSee('Beto Fora');
    }

    public function test_apagar_nota_adicionar_e_conversar_funcionam_na_pagina(): void
    {
        $nota = TicketNote::factory()->for($this->ticket)->create(['user_id' => $this->me->id]);
        $cartao = $this->msg(1, ['type' => 'contact', 'body' => 'Contato: Maria Souza (+55 16 99999-0001)', 'wa_message_id' => 'W1']);
        $from = $this->msg(2);

        $outro = User::factory()->admin()->create();
        $this->page($cartao, null, ['oldest' => false], $outro)->call('deleteNote', $nota->id)->assertForbidden();
        $this->assertNotNull(TicketNote::query()->find($nota->id));

        $pagina = $this->page($cartao, null, ['oldest' => false]);
        $pagina->call('deleteNote', $nota->id)->assertDispatched('toast-show', fn (string $event, array $params): bool => $params['slots']['text'] === 'Nota apagada.'
            && $params['action']['label'] === 'Desfazer' && $params['action']['event'] === 'undo-note-delete' && isset($params['action']['params']['token']));
        $this->assertNull(TicketNote::query()->find($nota->id));

        $pagina->call('addContact', $cartao->id, 0);
        $contato = Contact::query()->where('wa_id', '5516999990001@c.us')->firstOrFail();
        $pagina->call('chatWith', $cartao->id, 0)->assertDispatched('start-conversation', contactId: $contato->id);
        $this->assertNotNull($from);
    }

    public function test_autor_que_nao_le_mais_o_ticket_nao_apaga_a_nota(): void
    {
        $setor = Sector::factory()->create();
        $autor = User::factory()->create();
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
        $this->ticketEvent($this->ticket, 'claimed', $this->t->addMinute(), User::factory()->create(['name' => 'Ana Secreta']));
        $this->ticket->update(['sector_id' => Sector::factory()->create()->id]);
        $agente = User::factory()->create();

        $this->page(null, null, ['oldest' => true], $agente)->assertDontSee('segredo')->assertDontSee('nota-secreta')->assertDontSee('Ana Secreta');
    }

    public function test_usuario_sem_leitura_nao_cadastra_o_contato_do_cartao(): void
    {
        $cartao = $this->msg(1, ['type' => 'contact', 'body' => 'Contato: Maria Souza (+55 16 99999-0001)', 'wa_message_id' => 'W1']);
        $agente = User::factory()->create();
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

    public function test_a_viva_marca_so_as_20_ultimas_bolhas_para_animar_e_leva_a_ancora(): void
    {
        foreach (range(1, 25) as $n) {
            $ultima = $this->msg($n);
        }

        $html = $this->page(null, null, ['oldest' => true])->html();

        $this->assertSame(20, substr_count($html, 'wire:transition="message-'));
        $this->assertStringContainsString('data-newest-message-id="'.$ultima->id.'"', $html);
    }

    public function test_viva_sem_mensagem_leva_a_ancora_vazia(): void
    {
        $this->assertStringContainsString('data-newest-message-id=""', $this->page(null, null, ['oldest' => true])->html());
    }

    public function test_a_selada_nao_leva_ancora_nem_anima(): void
    {
        $um = $this->msg(1);
        $dois = $this->msg(2);

        $html = $this->page($um, $dois, ['oldest' => false])->html();

        $this->assertStringNotContainsString('data-newest-message-id', $html);
        $this->assertStringNotContainsString('wire:transition="message-', $html);
    }

    public function test_so_a_pagina_mais_antiga_abre_o_topo_sem_a_folga_de_linha_do_meio(): void
    {
        $this->msg(-3000);
        $primeira = $this->msg(1);

        // Sem item antes, o separador de dia é a primeira linha da conversa; com item antes (o lead), ele leva a folga do meio.
        $this->assertStringContainsString('text-ink-2 "', $this->page(null, null, ['oldest' => true])->html());
        $this->assertStringContainsString('text-ink-2 mt-2"', $this->page($primeira, null, ['oldest' => false])->html());
    }

    public function test_abrir_a_viva_nao_anima_e_mensagem_nova_depois_anima(): void
    {
        $this->msg(1);
        $pagina = $this->page(null, null, ['oldest' => true]);
        $this->assertTrue($pagina->effects['transition']['skip'] ?? false);

        $this->msg(2);
        $pagina->dispatch('transcript-page.'.$this->ticket->id.'.1');

        $this->assertNotTrue($pagina->effects['transition']['skip'] ?? false);
    }
}
