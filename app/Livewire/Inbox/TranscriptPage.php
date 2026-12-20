<?php

namespace App\Livewire\Inbox;

use App\Actions\Inbox\ContactFromCard;
use App\Models\Message;
use App\Models\User;
use App\Services\Inbox\TicketLookup;
use App\Services\Inbox\TicketNoteTrash;
use App\Services\Inbox\TranscriptQuery;
use App\Services\Inbox\TranscriptTimeline;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

use function assert;
use function max;

/**
 * Uma página da conversa: consulta só o seu intervalo `[from, to)` e só é redesenhada pelo evento com o seu nome. A viva (`to === null`)
 * anima a bolha nova e leva a âncora do envio; a selada nunca anima. Os valores padrão são seguros: uma aba aberta antes do deploy pode
 * mandar um snapshot sem as propriedades novas.
 */
class TranscriptPage extends Component
{
    /** O maior id de uma página sem mensagem. */
    private const NO_MESSAGE_ID = 0;

    /** Quanto o aviso de nota apagada fica na tela (ajuste fino). */
    private const TOAST_MS = 8000;

    /** Duração do destaque da nota nova (a animação leva 1,2 s) com folga. */
    private const NEW_NOTE_SECONDS = 3;

    #[Locked]
    public int $ticketId = 0;

    #[Locked]
    public int $pageId = 0;

    /** @var array{sent_at: string, id: int}|null */
    #[Locked]
    public ?array $from = null;

    /** @var array{sent_at: string, id: int}|null */
    #[Locked]
    public ?array $to = null;

    /** Só nota com id maior que este (e criada há pouco, de colega) ganha destaque. */
    #[Locked]
    public int $highlightNotesAfter = 0;

    /** Página mais antiga carregada: sem lead, para o dia e o autor do topo aparecerem. Só de montagem: quando surge página acima, o casco a remonta. */
    #[Locked]
    public bool $oldest = true;

    /** O maior id mostrado pela viva; crescer a partir de um valor conhecido é o que anima a bolha. */
    #[Locked]
    public ?int $newestId = null;

    /** Só a viva: o maior id de mensagem que o casco já conhecia, para a âncora do envio nunca ficar abaixo de uma mensagem recuperada. */
    #[Locked]
    public int $anchorFloor = 0;

    /**
     * Só a viva ouve a mensagem nova direto do Echo (o casco a pula no aviso): ela chega no mesmo POST, sem esperar o casco.
     *
     * @return array<string, string>
     */
    protected function getListeners(): array
    {
        return $this->to === null ? ['echo-private:ticket.'.$this->ticketId.',.message.created' => 'messageArrived'] : [];
    }

    /** A nota apagada e a restaurada movem a lista: é a única releitura que anima sem mensagem nova (o `Transcript::restoreNote` pede). */
    private bool $moveNotes = false;

    /** O Echo manda o payload como primeiro parâmetro: o método não o recebe, o render já relê a mensagem nova. */
    public function messageArrived(): void {}

    /** O aviso do casco (`animate` vem por nome, só no desfazer da nota). */
    #[On('transcript-page.{ticketId}.{pageId}')]
    public function refreshPage(bool $animate = false): void
    {
        $this->moveNotes = $animate;
    }

    /** Só o autor apaga a própria nota, e só enquanto ainda lê o ticket; o aviso oferece "Desfazer" (ver `Transcript::restoreNote`). */
    public function deleteNote(int $noteId, TicketNoteTrash $trash): void
    {
        if (! app(TicketLookup::class)->canSee($this->user(), $this->ticketId)) {
            return;
        }

        $note = $trash->find($this->ticketId, $noteId);

        if ($note === null) {
            return;
        }

        $this->authorize('delete', $note);

        $token = $trash->delete($note, $this->user());
        $this->moveNotes = true;

        Flux::toast(text: 'Nota apagada.', duration: self::TOAST_MS, action: ['label' => 'Desfazer', 'event' => 'undo-note-delete', 'params' => ['token' => $token]]);
    }

    /** "Adicionar aos contatos" no cartão de contato recebido: cria o contato (ou reaproveita o que já existe) sem duplicar. */
    public function addContact(int $messageId, int $index, ContactFromCard $fromCard): void
    {
        $fromCard($this->user(), $this->ticketId, $messageId, $index);
    }

    /** "Conversar" no cartão: garante o contato e abre a janela Nova conversa com ele. */
    public function chatWith(int $messageId, int $index, ContactFromCard $fromCard): void
    {
        $contact = $fromCard($this->user(), $this->ticketId, $messageId, $index);

        if ($contact !== null) {
            $this->dispatch('start-conversation', contactId: $contact->id);
        }
    }

    private function user(): User
    {
        $user = auth()->user();
        assert($user instanceof User);

        return $user;
    }

    public function render(TranscriptQuery $query): View
    {
        $user = $this->user();

        $data = $query->range($user, $this->ticketId, $this->from, $this->to, withLead: ! $this->oldest);
        $messages = $data['messages'];
        $live = $this->to === null;
        $newest = $messages->reduce(fn (int $max, Message $message): int => max($max, $message->id), self::NO_MESSAGE_ID);

        // Só a viva anima, e só quando o maior id cresce de um valor conhecido; abrir a página e qualquer outro render pulam a transição.
        if (! $this->moveNotes && (! $live || $this->newestId === null || $newest <= $this->newestId)) {
            $this->skipTransition();
        }

        if ($live) {
            $this->newestId = max($newest, $this->newestId);
        }

        $tz = config()->string('app.display_timezone');
        // Só a página mais antiga carregada ignora o lead (a consulta nem o busca); sem item antes de `from`, a primeira linha também é a primeira da conversa.
        $lead = $data['lead'];

        // `oldest` e `highlightNotesAfter` (propriedades públicas) já chegam à view.
        return view('livewire.inbox.transcript-page', [
            'live' => $live,
            'anchor' => max($newest, $this->anchorFloor) ?: '',
            'timeline' => app(TranscriptTimeline::class)->build($messages, $data['notes'], $tz, now(), $user, false, $lead, $data['ticket'], $data['events']),
            'hasLead' => $lead !== null,
            'quoted' => $data['quoted'],
            'recentIds' => $messages->take(-20)->pluck('id'),
            'tz' => $tz,
            'highlightNotesSince' => now()->subSeconds(self::NEW_NOTE_SECONDS),
        ]);
    }
}
