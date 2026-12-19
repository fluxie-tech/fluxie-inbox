<?php

namespace App\Livewire\Contacts;

use App\Actions\Contacts\CreateContact;
use App\Enums\TagScope;
use App\Enums\TicketStatus;
use App\Livewire\Concerns\ForgetsMissingTag;
use App\Models\Contact;
use App\Models\Tag;
use App\Support\TagList;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

use function array_values;
use function filter_var;
use function in_array;

#[Title('Contatos')]
class Index extends Component
{
    use ForgetsMissingTag;
    use WithPagination;

    private const PER_PAGE = 25;

    #[Url(as: 'q')]
    public string $search = '';

    /** Só etiquetas do contato (escopo `contato`). */
    #[Url(as: 'etiqueta')]
    public ?int $tagId = null;

    /** O contato da ficha. Ligado à URL (`?contato=ID`, o destino da busca Ctrl+K): fechar a gaveta zera e a URL volta limpa. */
    #[Url(as: 'contato')]
    public ?int $selectedId = null;

    /** A gaveta com a ficha do contato escolhido (`flux:modal` flyout). Fechar (Esc, ✕, clique fora) limpa a seleção. */
    public bool $showCard = false;

    public bool $showNew = false;

    public string $newPhone = '';

    public string $newName = '';

    public string $notice = '';

    /**
     * Os contatos que a última renderização desenhou (a página da lista). Um contato renomeado para fora do filtro já não está na
     * consulta, mas a linha velha ainda está na tela: este conjunto diz que ela precisa sair.
     *
     * @var list<int>
     */
    #[Locked]
    public array $shownIds = [];

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingTagId(): void
    {
        $this->resetPage();
    }

    protected function filterTagScope(): ?TagScope
    {
        return TagScope::CONTATO;
    }

    /** Chegou com `?contato=ID`: abre a gaveta; id que não existe é ignorado (e a URL limpa). */
    public function mount(): void
    {
        $this->forgetMissingTag();

        if ($this->selectedId === null) {
            return;
        }

        if (Contact::query()->whereKey($this->selectedId)->exists()) {
            $this->showCard = true;

            return;
        }

        $this->selectedId = null;
    }

    public function select(int $id): void
    {
        $this->selectedId = Contact::query()->findOrFail($id)->id;
        $this->showCard = true;
        $this->notice = '';
    }

    public function updatedShowCard(bool $open): void
    {
        if (! $open) {
            $this->selectedId = null;
        }
    }

    public function createContact(CreateContact $createContact): void
    {
        $this->validate([
            'newName' => ['required', 'string', 'max:120'],
            'newPhone' => ['required', 'string', 'max:32'],
        ], [
            'newName.required' => 'Informe o nome.',
            'newPhone.required' => 'Informe o telefone.',
        ]);

        try {
            $result = $createContact($this->newPhone, $this->newName);
        } catch (ValidationException $e) {
            $this->addError('newPhone', $e->validator->errors()->first('phone') ?: 'Telefone inválido.');

            return;
        }

        $this->selectedId = $result['contact']->id;
        $this->showCard = true;
        $this->notice = $result['created'] ? '' : 'Este número já estava cadastrado: abri o contato existente.';
        $this->reset('newPhone', 'newName', 'showNew');
    }

    /** O websocket avisou que algo mudou: a lista relê o banco; filtros e página (na URL) ficam como estão. */
    #[On('realtime-reconnected')]
    public function refresh(): void {}

    /**
     * Nome do contato mudou: só relê se ele é o da gaveta ou está na lista filtrada.
     *
     * @param  array{contact_id?: int|string}  $payload
     */
    #[On('echo-private:inbox,.contact.updated')]
    public function contactUpdated(array $payload = []): void
    {
        $contactId = filter_var($payload['contact_id'] ?? null, FILTER_VALIDATE_INT);

        if ($contactId === false || (! in_array($contactId, $this->shownIds, true) && $contactId !== $this->selectedId && ! $this->contacts()->whereKey($contactId)->exists())) {
            $this->skipRender();
        }
    }

    /** @return Builder<Contact> */
    private function contacts(): Builder
    {
        return Contact::query()
            ->search($this->search)
            ->when($this->tagId !== null, fn ($query) => $query->whereHas('tags', fn ($tags) => $tags->whereKey($this->tagId)))
            ->orderByRaw('lower(name) nulls last')
            ->orderBy('id');
    }

    public function render(): View
    {
        // Subconsultas na própria listagem: o "Último atendimento" não custa uma consulta por contato.
        $contacts = $this->contacts()->with('tags')
            ->withMax(['tickets as last_closed_at' => fn (Builder $tickets) => $tickets->where('status', TicketStatus::ENCERRADO->value)], 'closed_at')
            ->withExists(['tickets as has_open_ticket' => fn (Builder $tickets) => $tickets->where('status', '<>', TicketStatus::ENCERRADO->value)])
            ->paginate(self::PER_PAGE);
        $this->shownIds = array_values($contacts->getCollection()->map(fn (Contact $contact): int => $contact->id)->all());

        return view('livewire.contacts.index', [
            'tags' => TagList::sortedByName(Tag::query()->ofContact()->get()),
            'contacts' => $contacts,
        ]);
    }
}
