<?php

namespace App\Livewire\Inbox;

use App\Actions\Inbox\OpenTicketForAgent;
use App\Actions\Inbox\TakeoverTicket;
use App\Livewire\Inbox\Concerns\ActsOnMessages;
use App\Livewire\Inbox\Concerns\ComposesMessages;
use App\Livewire\Inbox\Concerns\TakesNotes;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\ReplyClaim;
use App\Services\Inbox\ResendTicketMessage;
use App\Services\Inbox\TicketLookup;
use App\Services\Inbox\TicketPanel;
use App\Services\Inbox\TicketQueueQuery;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * @SuppressWarnings("PHPMD.TooManyPublicMethods") o componente da tela é uma ação pública por interação (o Livewire exige)
 */
#[Title('Atendimento')]
#[Layout('layouts::inbox')]
class Inbox extends Component
{
    use ActsOnMessages;
    use ComposesMessages;
    use TakesNotes;

    private const ALREADY_CLOSED = 'Este ticket já foi encerrado por outra pessoa.';

    #[Locked]
    public ?int $ticketId = null;

    /** O ticket que estava aberto antes do atual, para o botão "Voltar". */
    public ?int $previousTicketId = null;

    public ?string $notice = null;

    /** Painel aberto sobre a conversa: `transfer`, `close` ou nenhum. Travado: só `openPanel`/`closePanel` o escrevem. */
    #[Locked]
    public ?string $panel = null;

    public ?int $transferSectorId = null;

    public string $transferNote = '';

    /** Quem fica com o ticket ao transferir; nulo = fila do setor. */
    public ?int $transferUserId = null;

    public string $closeReasonId = '';

    public string $closeSummary = '';

    /** Link de outra tela (`/inbox?ticket=ID`): abre o ticket, mas só se o usuário puder vê-lo. */
    public function mount(): void
    {
        $id = request()->integer('ticket');

        $ticket = $id > 0 ? $this->lookup()->readable($this->user(), $id) : null;

        if ($ticket !== null) {
            $this->open($ticket);

            // Vindo da janela "Nova conversa" com um ticket que já existia: o aviso e, se pode responder, o texto digitado.
            $handoff = $this->lookup()->handoff($this->user(), $ticket);
            $this->notice = $handoff['notice'];
            $this->draft = $handoff['draft'] ?? $this->draft;
        }
    }

    public function select(int $ticketId): void
    {
        $ticket = Ticket::findOrFail($ticketId);
        $this->authorize('view', $ticket);

        $this->open($ticket);
    }

    /** O corpo do `select`, para quem já leu o ticket e sabe que o usuário pode vê-lo. */
    private function open(Ticket $ticket): void
    {
        app(OpenTicketForAgent::class)($ticket, $this->user());

        if ($this->ticketId !== $ticket->id) {
            // Abrir um encerrado (do histórico ou de "Atendimentos anteriores") não pode fazer o atual sumir sem volta. Trocar de card na
            // fila é navegação comum: não deixa "Voltar ao ticket anterior" na tela.
            $this->previousTicketId = $ticket->isClosed() ? ($this->ticketId ?? $this->previousTicketId) : null;
            // O campo é um só: o texto de um ticket não pode aparecer (nem ser enviado) em outro. O rascunho fica no navegador.
            $this->reset('draft');
        }

        $this->ticketId = $ticket->id;
        $this->notice = null;
        $this->replyToId = null;
        $this->discardAttachments();
        $this->closePanel();
    }

    /** "Voltar para a lista": fecha a conversa sem marcar nada como visto. */
    public function deselect(): void
    {
        $this->ticketId = null;
        $this->notice = null;
        $this->replyToId = null;
        $this->discardAttachments();
        $this->closePanel();
    }

    /** Reabre o ticket que estava na tela antes; o id vem do navegador, então só abre o que o usuário ainda pode ver. */
    public function goBack(): void
    {
        $id = $this->previousTicketId;
        $this->previousTicketId = null;

        $ticket = $id !== null ? $this->lookup()->readable($this->user(), $id) : null;

        if ($ticket !== null) {
            $this->open($ticket);
            $this->previousTicketId = null;
        }
    }

    public function claim(): void
    {
        // Sem o filtro de visibilidade: quem perde a corrida ainda precisa receber o aviso, não um 404.
        $ticket = Ticket::findOrFail($this->ticketId);

        $replyClaim = app(ReplyClaim::class);
        $this->notice = $this->user()->can('claim', $ticket) ? $replyClaim->claim($this->user(), $ticket) : $replyClaim->lost($ticket);

        if ($this->notice !== null) {
            return;
        }

        // O card muda para "Em atendimento", às vezes muito abaixo: a lista rola até ele para não sumir de vista.
        $this->dispatch('queue-reveal', id: $ticket->id);
    }

    /**
     * `$seenAssignee` é o responsável que estava na tela: se o ticket mudou de mão no meio do caminho, a troca
     * não acontece e o usuário recebe o aviso.
     */
    public function takeover(int $seenAssignee): void
    {
        $ticket = $this->selected();
        $this->authorize('takeover', $ticket);

        $this->notice = (new TakeoverTicket)($ticket, $this->user(), $seenAssignee)
            ? null
            : 'Este ticket mudou de responsável antes de você tomá-lo.';
    }

    public function openPanel(string $panel): void
    {
        $ticket = $this->selected();
        $panel = $panel === 'close' ? 'close' : 'transfer';
        $this->authorize($panel, $ticket);

        $this->panel = $panel;
        $this->transferSectorId = $panel === 'transfer' ? $ticket->sector_id : null;
        $this->transferUserId = null;
        $this->resetErrorBag();
    }

    public function closePanel(): void
    {
        $this->reset('panel', 'transferSectorId', 'transferNote', 'transferUserId', 'closeReasonId', 'closeSummary');
        $this->resetErrorBag();
    }

    /**
     * Leva o "Não fecha sozinho" do ticket aberto ao estado que a tela mostrava ao clicar (`$paused`); só quem pode encerrar. Pedir o
     * estado, e não inverter o do banco, impede uma tela velha de desmarcar o que outra pessoa acabou de marcar.
     */
    public function toggleAutoClosePause(bool $paused): void
    {
        $this->toggleOption(
            fn (Ticket $ticket, User $user): bool => $this->ticketPanel()->setAutoClosePause($ticket, $user, $paused),
            'Outra pessoa já tinha mudado esta opção.',
        );
    }

    /** Silencia (ou religa) o alarme repetido do SLA estourado até a próxima resposta; mesma regra e mesmo cuidado do "Não fecha sozinho". */
    public function toggleSlaAlarm(bool $muted): void
    {
        $this->toggleOption(
            fn (Ticket $ticket, User $user): bool => $this->ticketPanel()->setSlaAlarmMuted($ticket, $user, $muted),
            'O alarme deste ticket já mudou: alguém respondeu ou mexeu nele agora.',
        );
    }

    /** Só quem pode encerrar muda a opção; `$set` devolve falso quando outra pessoa mudou antes, e `$conflict` é o aviso. */
    private function toggleOption(callable $set, string $conflict): void
    {
        $ticket = $this->selected();

        if ($this->closedNotice($ticket)) {
            return;
        }

        $this->authorize('close', $ticket);

        $this->notice = $set($ticket, $this->user()) ? null : $conflict;
    }

    /** Se o ticket já foi encerrado por outra pessoa, põe o aviso e devolve verdadeiro. */
    private function closedNotice(Ticket $ticket): bool
    {
        $closed = $this->ticketPanel()->alreadyClosed($ticket);

        if ($closed) {
            $this->notice = self::ALREADY_CLOSED;
        }

        return $closed;
    }

    /** A lista de pessoas é a do setor escolhido: trocar o setor desfaz a escolha. */
    public function updatedTransferSectorId(): void
    {
        $this->transferUserId = null;
    }

    public function transfer(): void
    {
        $ticket = $this->selected();

        // Outra pessoa mudou o ticket enquanto o painel estava aberto: aviso, não erro 403.
        if (! $this->user()->can('transfer', $ticket)) {
            $this->notice = 'Não foi possível transferir: o ticket mudou de responsável ou foi encerrado.';
            $this->closePanel();

            return;
        }

        if ($this->transferUserId !== null) {
            $this->authorize('transferToPerson', $ticket);
        }

        $this->validate($this->ticketPanel()->transferRules($ticket, $this->user(), $this->transferSectorId, $this->transferUserId), TicketPanel::transferMessages($ticket, $this->transferSectorId));

        $moved = $this->ticketPanel()->transfer($ticket, $this->user(), $this->transferSectorId, $this->transferUserId, $this->transferNote);

        $this->notice = match (true) {
            $moved => null,
            $this->transferUserId !== null => 'Não foi possível transferir: essa pessoa já está com o ticket ou ele foi encerrado.',
            default => 'Não foi possível transferir: o ticket já está nesse setor ou foi encerrado.',
        };
        $this->closePanel();
    }

    public function close(): void
    {
        $ticket = $this->selected();

        // Outra pessoa encerrou enquanto o painel estava aberto: aviso, não erro 403.
        if ($this->closedNotice($ticket)) {
            $this->closePanel();

            return;
        }

        $this->authorize('close', $ticket);

        $this->closeSummary = trim($this->closeSummary);
        $this->validate(TicketPanel::closeRules((int) $this->closeReasonId), TicketPanel::CLOSE_MESSAGES);

        $closed = $this->ticketPanel()->close($ticket, $this->user(), (int) $this->closeReasonId, $this->closeSummary);
        $this->closePanel();

        if (! $closed) {
            $this->notice = self::ALREADY_CLOSED;

            return;
        }

        // Fim do atendimento: confirma numa linha e volta ao resumo da fila, com o próximo cliente em destaque.
        Flux::toast(text: 'Ticket '.$ticket->protocol.' encerrado.', variant: 'success');
        $this->notice = null;
        $this->reset('ticketId', 'draft', 'replyToId');
        $this->discardAttachments();
    }

    /**
     * Reenvia, na mesma linha, uma mensagem que falhou. Falha que pode ter saído exige confirmação (o botão pede e chama de
     * novo com `$confirmed`); o servidor confere de novo, porque a tela sozinha não protege contra mensagem em dobro.
     */
    public function resend(int $messageId, bool $confirmed = false): void
    {
        $ticket = $this->selected();
        $this->authorize('reply', $ticket);

        $result = (new ResendTicketMessage)->forTicket($ticket, $messageId, $this->user(), $confirmed);

        $this->notice = match ($result) {
            ResendTicketMessage::CONFIRM => 'Confirme antes de reenviar: a mensagem pode já ter sido enviada.',
            ResendTicketMessage::NONE => 'Esta mensagem não pode ser reenviada.',
            default => null,
        };

        if ($result === ResendTicketMessage::SENT || $result === ResendTicketMessage::PENDING) {
            $this->dispatch('transcript-refresh');
        }
    }

    /**
     * O cabeçalho e o compositor só mudam com evento do ticket aberto; sem ticket aberto, o resumo do dia usa as contagens e
     * relê. O resto da fila é da `Queue`. O texto nunca viaja pelo websocket.
     *
     * @param  array{ticket_id?: int|string}  $payload
     */
    #[On('echo-private:inbox,.ticket.updated')]
    public function ticketUpdated(array $payload = []): void
    {
        $id = filter_var($payload['ticket_id'] ?? null, FILTER_VALIDATE_INT);

        // Sem ticket aberto (`??`) qualquer id válido relê, para o resumo.
        if ($id === false || $id !== ($this->ticketId ?? $id)) {
            $this->skipRender();
        }
    }

    /**
     * O nome do contato aparece no cabeçalho só do ticket aberto; sem ticket aberto o resumo espera a próxima leitura.
     *
     * @param  array{contact_id?: int|string}  $payload
     */
    #[On('echo-private:inbox,.contact.updated')]
    public function contactUpdated(array $payload = []): void
    {
        $contactId = filter_var($payload['contact_id'] ?? null, FILTER_VALIDATE_INT);

        if ($contactId !== match ($this->ticketId) {
            null => null,
            default => Ticket::query()->readableBy($this->user())->whereKey($this->ticketId)->value('contact_id'),
        }) {
            $this->skipRender();
        }
    }

    /** Eventos raros que mudam o cabeçalho e o compositor: só pedem nova leitura do banco. */
    #[On('echo-private:inbox,.channel.status')]
    #[On('contact-saved')]
    #[On('realtime-reconnected')]
    // As etiquetas mudaram no painel (ficha do contato ou etiquetas da conversa): relê na hora, sem esperar o websocket.
    #[On('tags-changed')]
    public function refresh(): void {}

    private function user(): User
    {
        $user = auth()->user();
        assert($user instanceof User);

        return $user;
    }

    private function lookup(): TicketLookup
    {
        return app(TicketLookup::class);
    }

    private function ticketPanel(): TicketPanel
    {
        return app(TicketPanel::class);
    }

    /**
     * O ticket aberto na tela, desde que o usuário ainda possa vê-lo (outro atendente pode ter assumido).
     */
    private function selected(): Ticket
    {
        return $this->lookup()->selected($this->user(), $this->ticketId);
    }

    public function render(): View
    {
        $this->skipTransition();

        $user = $this->user();
        $ticket = $this->lookup()->detailed($user, $this->ticketId);
        $panel = $this->ticketPanel();

        return view('livewire.inbox.inbox', [
            ...app(TicketQueueQuery::class)->conversation($user, $ticket),
            'ticket' => $ticket,
            'replyTo' => $this->replyBar($ticket?->id),
            'previous' => $this->lookup()->previous($user, $this->previousTicketId),
            ...$panel->abilities($user, $ticket),
            ...$panel->transferForm($this->panel, $ticket, $user, $this->transferSectorId),
            ...$panel->closeForm($this->panel, (int) $this->closeReasonId),
        ]);
    }
}
