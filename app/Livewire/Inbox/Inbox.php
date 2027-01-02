<?php

namespace App\Livewire\Inbox;

use App\Actions\Inbox\MarkTicketSeenByAgent;
use App\Actions\Inbox\TakeoverTicket;
use App\Enums\TicketStatus;
use App\Livewire\Concerns\CurrentUser;
use App\Livewire\Inbox\Concerns\ActsOnMessages;
use App\Livewire\Inbox\Concerns\AnswersShortcuts;
use App\Livewire\Inbox\Concerns\ComposesMessages;
use App\Livewire\Inbox\Concerns\ReopensTicket;
use App\Livewire\Inbox\Concerns\TakesNotes;
use App\Livewire\Inbox\Concerns\TogglesTicketOptions;
use App\Livewire\Inbox\Concerns\UndoesTicketChange;
use App\Models\Ticket;
use App\Services\Inbox\ConversationHandoff;
use App\Services\Inbox\ReplyClaim;
use App\Services\Inbox\ResendTicketMessage;
use App\Services\Inbox\TicketLookup;
use App\Services\Inbox\TicketPanel;
use App\Services\Inbox\TicketQueueQuery;
use App\Support\SidebarState;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Arr;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Fila')]
#[Layout('layouts::inbox')]
class Inbox extends Component
{
    use ActsOnMessages;
    use AnswersShortcuts;
    use ComposesMessages;
    use CurrentUser;
    use ReopensTicket;
    use TakesNotes;
    use TogglesTicketOptions;
    use UndoesTicketChange;

    /** Colunas do ticket que mudam a cada mensagem e não aparecem no cabeçalho, no compositor nem nos detalhes. */
    private const NOT_SHOWN = ['last_inbound_at', 'last_outbound_at', 'agent_seen_at', 'agent_seen_message_id', 'updated_at'];

    private const ALREADY_CLOSED = 'Esta conversa já foi encerrada por outra pessoa.';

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

    /** Impressão (`digestOf`) do último desenho. Só o servidor escreve. */
    #[Locked]
    public string $digest = '';

    /** Sentido da troca Fila ↔ conversa neste pedido (`forward` abre, `backward` volta); sem ele, o redesenho pula a transição. */
    private ?string $slide = null;

    /**
     * Link de outra tela (`/inbox?ticket=ID`): abre o ticket, mas só se o usuário puder vê-lo. O alerta de SLA do sino manda
     * `/inbox?atrasada=1`: abre a conversa estourada há mais tempo entre as que o usuário vê, a que está no alerta naquela hora.
     */
    public function mount(): void
    {
        $id = request()->boolean('atrasada')
            ? (Ticket::query()->slaBreachedFor($this->user())->orderBy('sla_due_at')->first(['id'])->id ?? 0)
            : request()->integer('ticket');

        $ticket = $id > 0 ? $this->lookup()->readable($this->user(), $id) : null;

        if ($ticket !== null) {
            $this->open($ticket);

            // Vindo da janela "Nova conversa" com um ticket que já existia: o aviso e, se pode responder, o texto digitado.
            $handoff = ConversationHandoff::pull($this->user(), $ticket);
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
        $this->slide = 'forward';

        // O websocket não devolve o visto à aba que o gerou: o "(N)" do título dela vai nesta resposta, sem outro pedido. Encerrado não marca visto.
        if (app(MarkTicketSeenByAgent::class)($ticket, $this->user())) {
            $this->dispatch('queue-unread', at: microtime(true), count: app(SidebarState::class)->unread($this->user()));
        }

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
        $this->slide = 'backward';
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

        // Tela velha de ticket já encerrado: o aviso é o de encerrado, não o de "fulano assumiu antes".
        if ($this->closedNotice($ticket)) {
            return;
        }

        $replyClaim = app(ReplyClaim::class);
        $notice = $this->user()->can('claim', $ticket) ? $replyClaim->claim($this->user(), $ticket) : $replyClaim->lost($this->user(), $ticket);

        if ($notice !== null) {
            $this->notice = $notice;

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
            : 'Esta conversa mudou de responsável antes de você assumi-la.';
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

        $this->dispatch('modal-show', name: $panel);
    }

    public function closePanel(): void
    {
        // O servidor também fecha o painel (transferiu, corrida): o modal precisa fechar junto. Se o diálogo já fechou, é inofensivo.
        if ($this->panel !== null) {
            $this->dispatch('modal-close', name: $this->panel);
        }

        $this->reset('panel', 'transferSectorId', 'transferNote', 'transferUserId', 'closeReasonId', 'closeSummary');
        $this->resetErrorBag();
    }

    /** Se o ticket já foi encerrado por outra pessoa, põe o aviso e devolve verdadeiro. */
    private function closedNotice(Ticket $ticket): bool
    {
        $closed = $ticket->isClosed();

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
            $this->notice = 'Não foi possível transferir: a conversa mudou de responsável ou foi encerrada.';
            $this->closePanel();

            return;
        }

        if ($this->transferUserId !== null) {
            $this->authorize('transferToPerson', $ticket);
        }

        $this->validate($this->ticketPanel()->transferRules($ticket, $this->user(), $this->transferSectorId, $this->transferUserId), TicketPanel::transferMessages($ticket, $this->transferSectorId));

        $wasPending = $ticket->inBotTriage();
        $eventId = $this->ticketPanel()->transfer($ticket, $this->user(), $this->transferSectorId, $this->transferUserId, $this->transferNote);
        $moved = $eventId !== null;

        if ($moved) {
            $this->dispatch('ticket-moved');
            $this->toast(TicketPanel::transferToast($ticket->sector_id, $this->transferUserId), null, $wasPending ? null : $eventId);
        }

        $this->notice = match (true) {
            $moved => null,
            $this->transferUserId !== null => 'Não foi possível transferir: essa pessoa já está com a conversa ou ela foi encerrada.',
            default => 'Não foi possível transferir: a conversa já está nesse setor ou foi encerrada.',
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

        $wasPending = $ticket->inBotTriage();
        $eventId = $this->ticketPanel()->close($ticket, $this->user(), (int) $this->closeReasonId, $this->closeSummary);
        $this->closePanel();

        if ($eventId === null) {
            $this->notice = self::ALREADY_CLOSED;

            return;
        }

        // Fim do atendimento: confirma numa linha e volta ao resumo da fila, com o próximo cliente em destaque.
        $this->toast('Conversa '.$ticket->protocol.' encerrada.', 'success', $wasPending ? null : $eventId);
        $this->dispatch('ticket-moved');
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
            ResendTicketMessage::CONFIRM => 'Confirme antes de tentar de novo: a mensagem pode já ter sido enviada.',
            ResendTicketMessage::NONE => 'Esta mensagem não pode ser reenviada.',
            default => null,
        };

        if ($result === ResendTicketMessage::CONFIRM) {
            // O navegador abre o diálogo e, se a pessoa confirma, volta por `resend-confirmed`.
            $this->dispatch('resend-confirmation', messageId: $messageId, question: 'Tentar de novo mesmo assim? Esta mensagem pode já ter sido enviada. Confira no celular do cliente antes de tentar de novo.');
        }

        if ($result === ResendTicketMessage::SENT || $result === ResendTicketMessage::PENDING) {
            $this->dispatch('transcript-refresh');
        }
    }

    /** O "sim" do diálogo aberto por `resend-confirmation`. */
    #[On('resend-confirmed')]
    public function resendConfirmed(int $messageId): void
    {
        $this->resend($messageId, true);
    }

    /**
     * O `ticket.updated` do ticket aberto (o navegador filtra, em inbox-events.js) chega a cada mensagem e quase nunca muda o cabeçalho, o
     * compositor ou os detalhes: sem mudança, nada é redesenhado.
     */
    public function ticketUpdated(): void
    {
        if ($this->digestOf($this->read()) === $this->digest) {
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

    /**
     * Impressão do que o desenho recebe. Entra tudo, menos o que muda a cada mensagem e a tela não mostra: assim um dado novo da view não fica
     * velho por esquecimento. O estado do SLA vai à parte, porque muda com a hora, e não com o ticket.
     *
     * @param  array<string, mixed>  $data
     */
    private function digestOf(array $data): string
    {
        $ticket = $data['ticket'] instanceof Ticket ? $data['ticket'] : null;

        return sha1(json_encode([
            Arr::except($data, ['ticket', 'clientPresence']),
            Arr::except($ticket?->toArray() ?? [], self::NOT_SHOWN),
            $ticket?->slaState(),
        ], JSON_THROW_ON_ERROR));
    }

    public function render(): View
    {
        $this->slide === null ? $this->skipTransition() : $this->transition(type: $this->slide);

        $data = $this->read();
        $this->digest = $this->digestOf($data);

        return view('livewire.inbox.inbox', $data);
    }

    /** @return array<string, mixed> */
    private function read(): array
    {
        $user = $this->user();
        $ticket = $this->lookup()->detailed($user, $this->ticketId);
        $panel = $this->ticketPanel();

        return [
            ...app(TicketQueueQuery::class)->conversation($user, $ticket),
            'ticket' => $ticket,
            'shortcuts' => $user->keyboard_shortcuts,
            'replyTo' => $this->replyBar($ticket?->id),
            'previous' => $this->lookup()->previous($user, $this->previousTicketId),
            'canReopen' => $ticket?->status === TicketStatus::ENCERRADO && $user->can('reopen', $ticket),
            ...$panel->abilities($user, $ticket),
            ...$panel->transferForm($this->panel, $ticket, $user, $this->transferSectorId),
            ...$panel->closeForm($this->panel, (int) $this->closeReasonId),
        ];
    }
}
