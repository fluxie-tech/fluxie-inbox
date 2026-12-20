<?php

namespace App\Livewire\Inbox;

use App\Enums\TagScope;
use App\Enums\TicketStatus;
use App\Events\TicketUpdated;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Support\TagList;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

use function assert;
use function json_encode;
use function sha1;

/**
 * Etiquetas da conversa no painel de detalhes: quem vê o ticket aberto aplica e tira (inclusive as que o bot pôs).
 * Cada mudança fica na auditoria do ticket e avisa a Fila. Ticket encerrado e histórico são só leitura.
 */
class TicketTags extends Component
{
    /** Quanto o aviso de remoção fica na tela (ajuste fino). */
    private const TOAST_MS = 6000;

    #[Locked]
    public int $ticketId;

    #[Locked]
    public bool $readonly = false;

    /** Digest do que a view desenhou (etiquetas aplicadas, disponíveis e `editable`): o evento sem mudança visível não redesenha. */
    #[Locked]
    public string $signature = '';

    /** Só tirar a etiqueta e desfazer movem os chips; adicionar, renomear e reler pulam a transição. */
    private bool $moveChips = false;

    /** @var array{applied: Collection<int, Tag>, available: Collection<int, Tag>, editable: bool}|null */
    private ?array $data = null;

    public function mount(int $ticketId, bool $readonly = false): void
    {
        $this->ticketId = $ticketId;
        $this->readonly = $readonly;
    }

    /** @return array<string, string> */
    protected function getListeners(): array
    {
        return ['echo-private:ticket.'.$this->ticketId.',.ticket.updated' => 'refresh'];
    }

    /**
     * Outra pessoa mudou o ticket: as etiquetas se atualizam sem esperar uma interação. Evento de outro ticket não redesenha;
     * a reconexão (sem payload) e o `tags.changed` relêem, e só redesenham se algo visível mudou.
     *
     * @param  array{ticket_id?: int|string}  $payload
     */
    #[On('realtime-reconnected')]
    #[On('echo-private:inbox,.tags.changed')]
    public function refresh(array $payload = []): void
    {
        $id = $payload['ticket_id'] ?? null;

        if ($id !== null && (int) $id !== $this->ticketId) {
            $this->skipRender();

            return;
        }

        if ($this->signatureOf($this->read()) === $this->signature) {
            $this->skipRender();
        }
    }

    /** Só etiqueta do escopo `conversa`. O evento só nasce se esta chamada de fato aplicou (duas pessoas ao mesmo tempo não duplicam). */
    public function addTag(int $tagId): void
    {
        $this->change($tagId, 'tag_added', Tag::query()->ofTicket(), fn (Ticket $ticket, Tag $tag): bool => $ticket->tags()->syncWithoutDetaching([$tag->id])['attached'] !== []);
    }

    public function removeTag(int $tagId): void
    {
        $this->moveChips = true;
        $tag = $this->change($tagId, 'tag_removed', Tag::query(), fn (Ticket $ticket, Tag $tag): bool => $ticket->tags()->detach($tag->id) > 0);

        if ($tag !== null) {
            $this->dispatch('tag-removed');
            // O Desfazer reaproveita `addTag`, que só aceita etiqueta da conversa: para outro escopo o aviso não promete o que não cumpre.
            Flux::toast(text: 'Etiqueta «'.$tag->name.'» removida.', duration: self::TOAST_MS, action: $tag->scope === TagScope::CONVERSA
                ? ['label' => 'Desfazer', 'event' => 'undo-ticket-tag', 'params' => ['ownerId' => $this->ticketId, 'tagId' => $tag->id]]
                : null);
        }
    }

    /** O "Desfazer" do aviso de remoção (o evento chega a todo painel aberto: só age o do próprio ticket). Reaproveita as regras do `addTag`. */
    #[On('undo-ticket-tag')]
    public function undoRemove(int $ownerId, int $tagId): void
    {
        if ($ownerId !== $this->ticketId) {
            return;
        }

        $this->moveChips = true;

        // A conversa pode ter sido encerrada depois da remoção: aviso, e não o 403 (modal de erro) do `addTag`. Se ela sumiu ou deixou de ser
        // visível, o painel inteiro já responde 404 (`ticket()`), e nenhum aviso chegaria.
        if ($this->ticket()->status === TicketStatus::ENCERRADO) {
            Flux::toast(variant: 'warning', text: 'A conversa foi encerrada; a etiqueta não voltou.', duration: self::TOAST_MS);

            return;
        }

        $this->addTag($tagId);
    }

    /**
     * Aplica ou tira na mesma transação do evento de auditoria, com o ticket travado para um encerramento no meio não deixar
     * etiqueta nova em ticket encerrado.
     *
     * @param  Builder<Tag>  $tags
     * @param  callable(Ticket, Tag): bool  $apply  true se mudou algo
     * @return Tag|null a etiqueta, se esta chamada de fato mudou algo
     */
    private function change(int $tagId, string $type, Builder $tags, callable $apply): ?Tag
    {
        abort_if($this->readonly, 403);

        $tag = $tags->find($tagId);

        if ($tag === null) {
            return null;
        }

        $locked = null;
        $ticket = DB::transaction(function () use ($tag, $tags, &$locked, $type, $apply): ?Ticket {
            // Releitura travada, com o mesmo escopo da busca: quem apaga a etiqueta espera este commit, e a que já foi apagada sai sem erro de chave estrangeira.
            $locked = $tags->sharedLock()->find($tag->id);

            if ($locked === null) {
                return null;
            }

            $ticket = $this->ticket(lock: true);
            abort_if($ticket->status === TicketStatus::ENCERRADO, 403);

            if (! $apply($ticket, $locked)) {
                return null;
            }

            TicketEvent::create(['ticket_id' => $ticket->id, 'type' => $type, 'actor_user_id' => auth()->id(), 'payload' => ['tag_id' => $locked->id, 'tag' => $locked->name]]);

            return $ticket;
        });

        if ($ticket === null) {
            return null;
        }

        $this->data = null;
        TicketUpdated::dispatch($ticket);
        // O aviso pelo Reverb chega a todos; este, ao navegador de quem editou, atualiza o card da fila sem depender dele.
        $this->dispatch('tags-changed');

        return $locked;
    }

    /** O filho não confia no pai: confere de novo se o usuário vê o ticket. */
    private function ticket(bool $lock = false): Ticket
    {
        $user = auth()->user();
        assert($user instanceof User);

        return Ticket::query()->readableBy($user)->when($lock, fn ($query) => $query->lockForUpdate())->find($this->ticketId) ?? abort(404);
    }

    /** @return array{applied: Collection<int, Tag>, available: Collection<int, Tag>, editable: bool} lido uma vez por requisição */
    private function read(): array
    {
        if ($this->data !== null) {
            return $this->data;
        }

        $ticket = $this->ticket();
        $applied = TagList::sortedByName($ticket->tags()->get());

        return $this->data = [
            'applied' => $applied,
            'available' => TagList::sortedByName(Tag::query()->ofTicket()->whereNotIn('id', $applied->pluck('id'))->get()),
            'editable' => ! $this->readonly && $ticket->status !== TicketStatus::ENCERRADO,
        ];
    }

    /** @param  array{applied: Collection<int, Tag>, available: Collection<int, Tag>, editable: bool}  $data */
    private function signatureOf(array $data): string
    {
        return sha1(json_encode([TagList::visible($data['applied']), TagList::visible($data['available']), $data['editable']], JSON_THROW_ON_ERROR));
    }

    public function render(): View
    {
        $data = $this->read();
        $this->signature = $this->signatureOf($data);

        if (! $this->moveChips) {
            $this->skipTransition();
        }

        return view('livewire.inbox.ticket-tags', $data);
    }
}
