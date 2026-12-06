<?php

namespace App\Livewire\Inbox;

use App\Actions\Inbox\ContactFromCard;
use App\Actions\Inbox\MarkTicketSeenByAgent;
use App\Jobs\MarkTicketSeenJob;
use App\Models\Message;
use App\Models\User;
use App\Services\Inbox\TicketLookup;
use App\Services\Inbox\TicketNoteTrash;
use App\Services\Inbox\TranscriptQuery;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Renderless;
use Livewire\Component;

/**
 * As mensagens do ticket aberto. Vive fora do `Inbox` para que só um evento de mensagem (ou o `transcript-refresh`
 * que o `Inbox` dispara depois de enviar) o renderize: digitar, abrir painéis e eventos da lista não o tocam.
 */
class Transcript extends Component
{
    #[Locked]
    public int $ticketId;

    /** A aba está visível? O navegador atualiza (resources/js/transcript-visibility.js): em segundo plano a mensagem fica não lida. */
    public bool $visible = true;

    /** Duração do destaque da nota nova (a animação leva 1,2 s) com folga. */
    private const NEW_NOTE_SECONDS = 3;

    /** O id da mensagem mais nova já mostrada: crescer a partir de um valor conhecido é o que anima a bolha. */
    #[Locked]
    public ?int $newestId = null;

    /** Maior id de nota que já existia no primeiro render (fixo): só nota com id maior e criada há pouco ganha destaque. */
    #[Locked]
    public ?int $newestNoteId = null;

    /**
     * A mensagem mais antiga mostrada, `(sent_at, id)`: fixada no primeiro render e recuada só por "Ver anteriores", de modo que mensagem
     * nova só soma e a mais antiga não sai da tela.
     *
     * @var array{sent_at: string, id: int}|null
     */
    #[Locked]
    public ?array $from = null;

    /** @return array<string, string> */
    public function getListeners(): array
    {
        $channel = 'echo-private:ticket.'.$this->ticketId;

        return [
            $channel.',.message.created' => 'refreshForEvent',
            $channel.',.message.status' => 'refreshForEvent',
            $channel.',.ticket.updated' => 'refreshForEvent',
        ];
    }

    /** @param  array<string, mixed>  $payload */
    public function refreshForEvent(array $payload = []): void
    {
        $id = $payload['ticket_id'] ?? null;

        if (! is_numeric($id) || (int) $id !== $this->ticketId) {
            $this->skipRender();

            return;
        }

        // Só `message.created` traz `direction`. Mensagem do cliente no ticket que está na tela: o atendente a vê, o cliente recebe o "visto".
        if (($payload['direction'] ?? null) === 'in') {
            MarkTicketSeenJob::dispatch($this->ticketId);

            if ($this->visible) {
                $this->markSeenByAgent();
            }
        }
    }

    /** A aba voltou a ficar visível: o que chegou em segundo plano conta como visto agora. */
    #[Renderless]
    public function seen(): void
    {
        $this->markSeenByAgent();
    }

    /** Só vale para quem pode ver o ticket (e, dentro da ação, só para o responsável ou em ticket sem responsável). */
    private function markSeenByAgent(): void
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return;
        }

        $ticket = app(TicketLookup::class)->readable($user, $this->ticketId);

        if ($ticket !== null) {
            app(MarkTicketSeenByAgent::class)($ticket, $user);
        }
    }

    public function loadOlder(TranscriptQuery $query): void
    {
        $user = auth()->user();
        assert($user instanceof User);

        if ($this->from !== null) {
            $this->from = $query->older($user, $this->ticketId, $this->from) ?? $this->from;
        }
    }

    #[On('transcript-refresh')]
    #[On('realtime-reconnected')]
    public function refresh(): void {}

    /**
     * Só o autor apaga a própria nota; fica o rastro na auditoria do ticket. Sem confirmação: o aviso oferece "Desfazer" por 60 s
     * (a nota fica guardada no cache do usuário sob um token aleatório).
     */
    public function deleteNote(int $noteId, TicketNoteTrash $trash): void
    {
        $note = $trash->find($this->ticketId, $noteId);

        if ($note === null) {
            return;
        }

        $this->authorize('delete', $note);

        $user = auth()->user();
        assert($user instanceof User);

        $token = $trash->delete($note, $user);

        Flux::toast(text: 'Nota apagada.', duration: 8000, action: ['label' => 'Desfazer', 'event' => 'undo-note-delete', 'params' => ['token' => $token]]);
    }

    /** O "Desfazer" do aviso: recria a nota idêntica (mesmo autor, origem e horário), uma vez só, e só neste ticket. */
    #[On('undo-note-delete')]
    public function restoreNote(string $token, TicketNoteTrash $trash): void
    {
        $user = auth()->user();

        if ($user instanceof User) {
            $trash->restore($user, $this->ticketId, $token);
        }
    }

    /** "Adicionar aos contatos" no cartão de contato recebido: cria o contato (ou reaproveita o que já existe) sem duplicar. */
    public function addContact(int $messageId, int $index, ContactFromCard $fromCard): void
    {
        $fromCard($this->ticketId, $messageId, $index);
    }

    /** "Conversar" no cartão: garante o contato e abre a janela Nova conversa com ele. */
    public function chatWith(int $messageId, int $index, ContactFromCard $fromCard): void
    {
        $contact = $fromCard($this->ticketId, $messageId, $index);

        if ($contact !== null) {
            $this->dispatch('start-conversation', contactId: $contact->id);
        }
    }

    public function render(TranscriptQuery $query): View
    {
        $user = auth()->user();
        assert($user instanceof User);

        $data = $query->for($user, $this->ticketId, $this->from);
        $this->from ??= $data['oldest'];
        // A lista vem por `sent_at`: o maior id (0 na conversa vazia) é o que nunca regride.
        $newest = $data['messages']->reduce(fn (int $max, Message $message): int => max($max, $message->id), 0);

        // Só a mensagem nova anima (entra a bolha); abrir a conversa e qualquer outro render pulam a transição.
        if ($this->newestId === null || $newest <= $this->newestId) {
            $this->skipTransition();
        }

        $this->newestId = max($newest, (int) $this->newestId);

        // Nota nova de colega ganha um destaque breve; a do próprio autor e tudo que já estava na tela, não.
        // A base é a do primeiro render e não anda: renders seguintes dentro da janela mantêm a marca e a animação não corta.
        $this->newestNoteId ??= max([0, ...array_map('intval', $data['notes']->modelKeys())]);
        $data['highlightNotesAfter'] = $this->newestNoteId;
        $data['highlightNotesSince'] = now()->subSeconds(self::NEW_NOTE_SECONDS);

        return view('livewire.inbox.messages', $data);
    }
}
