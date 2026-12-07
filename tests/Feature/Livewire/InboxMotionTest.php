<?php

namespace Tests\Feature\Livewire;

use App\Enums\DeliveryStatus;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Livewire\Inbox\Inbox;
use App\Livewire\Inbox\Queue as QueueComponent;
use App\Livewire\Inbox\Transcript;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Concerns\MountsTranscriptPage;
use Tests\TestCase;

/** Movimento da fila e da bolha nova: anima só quando chegou mensagem (View Transitions do Livewire; o visual se confere no navegador). */
class InboxMotionTest extends TestCase
{
    use MountsTranscriptPage;
    use RefreshDatabase;

    private User $me;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();

        $this->me = User::factory()->create(['role' => UserRole::ATENDENTE]);
        $this->ticket = Ticket::factory()->create([
            'channel_id' => Channel::factory()->connected()->create()->id,
            'contact_id' => Contact::factory()->create()->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $this->me->id,
        ]);
    }

    private function inbox(): Testable
    {
        return Livewire::actingAs($this->me)->test(Inbox::class)->call('select', $this->ticket->id);
    }

    /** A Fila com a conversa aberta (o `Inbox` passa o ticket por `openTicketId`). */
    private function queue(): Testable
    {
        return Livewire::actingAs($this->me)->test(QueueComponent::class, ['openTicketId' => $this->ticket->id]);
    }

    /** O casco: só a lista de páginas; ele nunca anima. */
    private function transcript(): Testable
    {
        return Livewire::actingAs($this->me)->test(Transcript::class, ['ticketId' => $this->ticket->id]);
    }

    /** A página viva (a conversa inteira numa só): é ela que anima a bolha nova. */
    private function viva(): Testable
    {
        return $this->transcriptPage($this->me, $this->ticket);
    }

    private function mensagens(int $quantas): void
    {
        for ($i = 0; $i < $quantas; $i++) {
            $this->mensagem(now()->subMinutes($quantas - $i));
        }
    }

    private function mensagem(CarbonInterface $sentAt): Message
    {
        return Message::factory()->for($this->ticket)->create(['sent_at' => $sentAt]);
    }

    private function pulou(Testable $t): bool
    {
        return ($t->effects['transition']['skip'] ?? false) === true;
    }

    public function test_ver_anteriores_nao_anima(): void
    {
        $this->mensagens(60);
        $t = $this->transcript();

        $this->assertTrue($this->pulou($t->call('loadOlder')));
    }

    public function test_a_mensagem_que_chega_anima_a_fila(): void
    {
        $this->assertFalse($this->pulou($this->entrada($this->queue())));
    }

    /** O fluxo real: o `message.created` de entrada não redesenha; o `ticket.updated` seguinte redesenha e anima. */
    private function entrada(Testable $fila): Testable
    {
        $fila->dispatch('echo-private:inbox,.message.created', ['ticket_id' => $this->ticket->id, 'message_id' => 1, 'type' => 'message.created', 'direction' => 'in']);
        $this->assertArrayNotHasKey('html', $fila->effects);

        return $fila->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => $this->ticket->id]);
    }

    public function test_abrir_ticket_trocar_aba_e_buscar_nao_animam(): void
    {
        $t = $this->inbox();
        $this->assertTrue($this->pulou($t));

        $this->assertTrue($this->pulou($t->call('select', $this->ticket->id)));
        $this->assertTrue($this->pulou($t->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => $this->ticket->id])));

        $fila = $this->queue();
        $this->assertTrue($this->pulou($fila));
        $this->assertTrue($this->pulou($fila->set('tab', 'meus')));
        $this->assertTrue($this->pulou($fila->set('search', 'maria')));
        $this->assertTrue($this->pulou($fila->dispatch('echo-private:inbox,.ticket.updated')));
    }

    public function test_o_card_aberto_leva_o_nome_da_transicao(): void
    {
        $this->queue()->assertSeeHtml('wire:transition="card-'.$this->ticket->id.'"');
    }

    public function test_so_as_vinte_ultimas_mensagens_levam_nome(): void
    {
        $this->mensagens(25);

        preg_match_all('/wire:transition="message-(\d+)"/', $this->viva()->html(), $achadas);
        $ultimas = Message::query()->orderByDesc('id')->limit(20)->pluck('id')->map(fn ($id) => (string) $id)->all();

        $this->assertEqualsCanonicalizing($ultimas, $achadas[1]);
    }

    public function test_a_conversa_sem_mensagem_nova_nao_anima_e_com_mensagem_nova_anima(): void
    {
        $this->mensagens(2);
        $t = $this->viva();

        $this->assertTrue($this->pulou($t->call('$refresh')));

        $this->mensagens(1);

        $this->assertFalse($this->pulou($t->call('$refresh')));
        $this->assertTrue($this->pulou($t->call('$refresh')));
    }

    public function test_mensagem_de_id_maior_e_horario_antigo_anima_e_depois_nada_anima(): void
    {
        $t0 = now()->subHour();
        $this->mensagem($t0->copy()->addMinutes(10));
        $this->mensagem($t0->copy()->addMinutes(30));
        $t = $this->viva();

        // Entre as duas pelo horário (mais antiga que a última, mas dentro do cursor da tela).
        $this->mensagem($t0->copy()->addMinutes(20));
        $this->assertFalse($this->pulou($t->call('$refresh')));

        // O guardado é o maior id, não o da última por horário: sem mensagem nova, nada anima.
        $this->assertTrue($this->pulou($t->call('$refresh')));
    }

    public function test_id_que_nao_passa_do_guardado_nao_anima_mesmo_depois_de_a_lista_encolher(): void
    {
        $this->mensagem(now()->subMinutes(3));
        $t = $this->viva();
        $ultima = $this->mensagem(now()->subMinutes(2));
        $this->assertFalse($this->pulou($t->call('$refresh')));

        // A lista encolhe (o maior id sai): o guardado não regride...
        $id = $ultima->id;
        $ultima->delete();
        $this->assertTrue($this->pulou($t->call('$refresh')));

        // ...então voltar um id que não passa dele não anima.
        Message::factory()->for($this->ticket)->create(['id' => $id, 'sent_at' => now()]);
        $this->assertTrue($this->pulou($t->call('$refresh')));
    }

    public function test_a_primeira_mensagem_de_uma_conversa_vazia_anima(): void
    {
        $t = $this->viva();
        $this->assertTrue($this->pulou($t->call('$refresh')));

        $this->mensagens(1);

        $this->assertFalse($this->pulou($t->call('$refresh')));
    }

    public function test_status_de_mensagem_existente_nao_anima_a_conversa(): void
    {
        $this->mensagens(2);
        $casco = $this->transcript();
        $viva = $this->viva();

        Message::query()->latest('id')->firstOrFail()->update(['delivery_status' => DeliveryStatus::READ]);
        $casco->dispatch('echo-private:ticket.'.$this->ticket->id.',.message.status', payload: ['ticket_id' => $this->ticket->id]);

        // O casco nem se redesenha; a página que recebe o aviso relê a mensagem sem animar.
        $this->assertArrayNotHasKey('html', $casco->effects);
        $this->assertTrue($this->pulou($viva->dispatch('transcript-page.'.$this->ticket->id.'.1')));
    }

    public function test_a_mensagem_que_chega_com_ticket_aberto_anima_a_fila(): void
    {
        $this->mensagens(1);

        $this->assertFalse($this->pulou($this->entrada($this->queue())));
    }

    public function test_os_nomes_das_transicoes_sao_unicos_na_pagina(): void
    {
        $this->mensagens(5);

        preg_match_all('/wire:transition="([^"]+)"/', $this->queue()->html().$this->inbox()->html(), $nomes);

        $this->assertNotEmpty($nomes[1]);
        $this->assertSame($nomes[1], array_values(array_unique($nomes[1])));
    }

    public function test_os_conteineres_rolaveis_levam_a_classe_do_nome(): void
    {
        $this->assertMatchesRegularExpression('/class="[^"]*\bvt-queue-list\b[^"]*overflow-y-auto/', $this->queue()->html());
        $this->assertMatchesRegularExpression('/class="[^"]*\bvt-talk-list\b[^"]*overflow-y-auto/', $this->inbox()->html());
    }

    public function test_o_css_contem_o_grupo_contido_e_a_raiz_sem_nome(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));

        $this->assertStringContainsString('view-transition-group: contain', $css);
        $this->assertStringContainsString('::view-transition-group-children(queue-list)', $css);
        $this->assertStringContainsString('::view-transition-group-children(talk-list)', $css);
        $this->assertStringContainsString('overflow: clip', $css);
        $this->assertMatchesRegularExpression('/:root\s*\{\s*view-transition-name:\s*none/', $css);
        $this->assertMatchesRegularExpression('/::view-transition\s*\{\s*pointer-events:\s*none/', $css);
        $this->assertStringContainsString('@supports not (view-transition-group: contain)', $css);
        preg_match('/@supports not \(view-transition-group: contain\) \{(.*?)
\}/s', $css, $bloco);
        $this->assertMatchesRegularExpression('/::view-transition-new\(\*\):only-child[^{]*\{[^}]*animation:\s*none/', $bloco[1] ?? '');
    }
}
