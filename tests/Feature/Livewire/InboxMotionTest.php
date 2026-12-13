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
use App\Models\TicketNote;
use App\Models\User;
use App\Services\Inbox\TicketNoteTrash;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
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

    /** Um ticket a mais na Fila da pessoa (mesmo canal e contato novos). */
    private function outroTicket(): Ticket
    {
        return Ticket::factory()->create([
            'channel_id' => $this->ticket->channel_id,
            'contact_id' => Contact::factory()->create()->id,
            'status' => TicketStatus::EM_ATENDIMENTO,
            'assigned_user_id' => $this->me->id,
        ]);
    }

    /** Cada ação muda a Fila como o produto muda: o servidor só deixa animar com 1 a 20 mudanças. */
    private function agir(string $acao, Testable $fila): Testable
    {
        $evento = fn (int $id) => $fila->dispatch('echo-private:inbox,.ticket.updated', ['ticket_id' => $id]);

        return match ($acao) {
            'chegada' => $evento($this->outroTicket()->id),
            'encerrar' => $this->encerrar($fila),
            'trocar de aba' => $fila->set('tab', 'encerrados'),
            'buscar' => $fila->set('search', 'zzzz'),
            'sem mudança' => $fila->call('$refresh'),
            '20 chegadas' => $this->chegadas($fila, 20),
            '21 chegadas' => $this->chegadas($fila, 21),
        };
    }

    private function encerrar(Testable $fila): Testable
    {
        $this->ticket->update(['status' => TicketStatus::ENCERRADO]);

        return $fila->dispatch('ticket-moved');
    }

    private function chegadas(Testable $fila, int $quantas): Testable
    {
        for ($i = 0; $i < $quantas; $i++) {
            $this->outroTicket();
        }

        return $fila->call('$refresh');
    }

    /** @return array<string, array{string, bool}> */
    public static function acoesDaFila(): array
    {
        return [
            'chegada em tempo real' => ['chegada', true],
            'encerrar' => ['encerrar', true],
            'trocar de aba' => ['trocar de aba', true],
            'buscar' => ['buscar', true],
            'sem mudança' => ['sem mudança', false],
            'exatamente 20 mudanças' => ['20 chegadas', true],
            'mais de 20 mudanças' => ['21 chegadas', false],
        ];
    }

    #[DataProvider('acoesDaFila')]
    public function test_a_fila_anima_de_1_a_20_mudancas(string $acao, bool $anima): void
    {
        $fila = $this->queue();
        $this->assertFalse($fila->get('animate'), 'o primeiro desenho nunca anima');

        $this->assertSame($anima, $this->agir($acao, $fila)->get('animate'));
    }

    /** @return array<string, array{string, ?string}> o sentido da transição de página do Inbox; null = pula. */
    public static function acoesDoInbox(): array
    {
        return [
            'abrir a conversa' => ['select', 'forward'],
            'voltar ao ticket anterior' => ['goBack', 'forward'],
            'voltar para a Fila' => ['deselect', 'backward'],
            'redesenho sem mudança' => ['$refresh', null],
            'fechar o painel' => ['closePanel', null],
        ];
    }

    /** O Inbox só anima a troca Fila ↔ conversa (no celular; o CSS decide), e pelo sentido: o resto pula. */
    #[DataProvider('acoesDoInbox')]
    public function test_o_inbox_anima_so_a_troca_entre_a_fila_e_a_conversa(string $acao, ?string $sentido): void
    {
        $outro = $this->outroTicket();
        $outro->update(['status' => TicketStatus::ENCERRADO]);
        $t = Livewire::actingAs($this->me)->test(Inbox::class);
        $this->assertTrue($this->pulou($t), 'o primeiro desenho nunca anima');
        $t->call('select', $this->ticket->id)->call('select', $outro->id);

        $depois = match ($acao) {
            'select' => $t->call('select', $this->ticket->id),
            'goBack' => $t->call('goBack'),
            default => $t->call($acao),
        };

        $this->assertSame($sentido, $depois->effects['transition']['type'] ?? null);
        $this->assertSame($sentido === null, $this->pulou($depois));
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

    public function test_mensagem_nova_pelo_echo_na_pagina_viva_anima_a_bolha(): void
    {
        $this->mensagens(1);
        $viva = $this->viva();
        $this->mensagem(now());

        $depois = $viva->dispatch('echo-private:ticket.'.$this->ticket->id.',.message.created', ['ticket_id' => $this->ticket->id]);

        $depois->assertHasNoErrors();
        $this->assertFalse($this->pulou($depois));
    }

    public function test_status_de_mensagem_existente_nao_anima_a_conversa(): void
    {
        $this->mensagens(2);
        $casco = $this->transcript();
        $viva = $this->viva();

        Message::query()->latest('id')->firstOrFail()->update(['delivery_status' => DeliveryStatus::READ]);
        $casco->dispatch('echo-private:ticket.'.$this->ticket->id.',.message.status', payload: ['ticket_id' => $this->ticket->id]);

        // A página que recebe o aviso relê a mensagem sem animar.
        $this->assertTrue($this->pulou($viva->dispatch('transcript-page.'.$this->ticket->id.'.1')));
    }

    /** @return array<string, array{string, bool}> */
    public static function acoesDaConversaComNota(): array
    {
        return [
            'apagar a nota' => ['apagar', true],
            'desfazer: a página que contém a nota redesenha' => ['desfazer', true],
        ];
    }

    #[DataProvider('acoesDaConversaComNota')]
    public function test_a_nota_apagada_e_a_restaurada_animam_a_pagina_e_o_resto_nao(string $acao, bool $anima): void
    {
        $this->mensagens(2);
        $nota = TicketNote::factory()->for($this->ticket)->create(['user_id' => $this->me->id]);
        $viva = $this->viva();
        $evento = 'transcript-page.'.$this->ticket->id.'.1';

        $depois = match ($acao) {
            'apagar' => $viva->call('deleteNote', $nota->id),
            'desfazer' => $viva->dispatch($evento, animate: true),
        };

        $this->assertSame($anima, ! $this->pulou($depois));
    }

    public function test_desfazer_a_nota_manda_a_pagina_dona_redesenhar_com_transicao(): void
    {
        $nota = TicketNote::factory()->for($this->ticket)->create(['user_id' => $this->me->id]);
        $token = app(TicketNoteTrash::class)->delete($nota, $this->me);

        $this->transcript()->call('restoreNote', $token)
            ->assertDispatched('transcript-page.'.$this->ticket->id.'.1', animate: true);

        $this->assertSame(1, TicketNote::query()->where('ticket_id', $this->ticket->id)->count());
    }
}
