<?php

namespace App\Livewire\Contacts;

use App\Actions\Contacts\ChangeContactPhone;
use App\Actions\Contacts\ContactTags;
use App\Actions\Contacts\PullContactFromGoogle;
use App\Actions\Contacts\ResyncContact;
use App\Actions\Contacts\SaveContact;
use App\Livewire\Forms\ContactForm;
use App\Models\Contact;
use App\Models\User;
use App\Services\Contacts\ContactCardData;
use App\Support\PhoneFormat;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/** Ficha editável do contato: vive no painel do inbox e na tela Contatos. */
class ContactCard extends Component
{
    /** Rótulos do formulário da ficha, por campo do `GoogleToContact`. */
    private const GOOGLE_LABELS = [
        'name' => 'Nome', 'phone2' => 'Outro telefone', 'email' => 'E-mail', 'company' => 'Empresa', 'job_title' => 'Cargo',
        'address' => 'Endereço', 'notes' => 'Observações', 'birthday' => 'Aniversário', 'urls' => 'Sites',
    ];

    /** @var list<array{label: string, before: string, after: string}> o que o Google mudaria, para o modal de confirmação */
    public array $googleChanges = [];

    #[Locked]
    public int $contactId;

    public ContactForm $form;

    /** No Inbox a ficha abre em resumo; o formulário só aparece em "Editar". Em Contatos (gaveta) abre na ficha de leitura, também com "Editar". */
    public bool $compact = false;

    public bool $editing = false;

    /** Correção do número de WhatsApp (só administrador e supervisor): campo aberto e o texto digitado. */
    public bool $changingPhone = false;

    public string $phone = '';

    /** O ticket em que a ficha está aberta: não entra na lista de atendimentos anteriores. */
    #[Locked]
    public ?int $currentTicketId = null;

    /** Histórico: só leitura, sem o botão Editar. */
    #[Locked]
    public bool $readonly = false;

    /** Só tirar a etiqueta e desfazer movem os chips; adicionar e qualquer outra releitura pulam a transição. */
    private bool $moveChips = false;

    public function mount(int $contactId, bool $compact = false, bool $readonly = false, ?int $currentTicketId = null): void
    {
        $this->currentTicketId = $currentTicketId;
        $this->contactId = $contactId;
        $this->compact = $compact;
        $this->readonly = $readonly;
        $this->form->fillFrom($this->contact());
    }

    public function toggleEdit(): void
    {
        abort_if($this->readonly, 403);

        $this->editing = ! $this->editing;
        $this->form->fillFrom($this->contact());
        $this->resetErrorBag();
    }

    public function startPhone(): void
    {
        abort_if($this->readonly, 403);
        $this->authorize('updatePhone', $this->contact());

        $this->phone = PhoneFormat::display($this->contact()->wa_id);
        $this->changingPhone = true;
        $this->resetErrorBag('phone');
    }

    public function cancelPhone(): void
    {
        $this->changingPhone = false;
        $this->resetErrorBag('phone');
    }

    /** A recusa da ação (ValidationException no campo `phone`) o Livewire põe no campo; o sucesso fecha a edição. */
    public function changePhone(ChangeContactPhone $change): void
    {
        abort_if($this->readonly, 403);
        $contact = $this->contact();
        $this->authorize('updatePhone', $contact);

        $user = auth()->user();
        assert($user instanceof User);
        $change($user, $contact, $this->phone);

        $this->changingPhone = false;
        $this->dispatch('contact-saved', contactId: $this->contactId);
    }

    public function save(SaveContact $saveContact): void
    {
        abort_if($this->readonly, 403);

        $this->form->validate();

        $saveContact($this->contact(), $this->form->payload());
        $this->editing = false;

        $this->dispatch('contact-saved', contactId: $this->contactId);
    }

    public function previewGoogle(PullContactFromGoogle $pull): void
    {
        abort_if($this->readonly, 403);

        $result = $pull->preview($this->contact());

        if ($result['status'] !== 'diff') {
            $this->googleNotice($result['status']);

            return;
        }

        $this->googleChanges = $this->describeChanges($result['changes']);
        $this->dispatch('modal-show', name: 'google-pull-'.$this->contactId);
    }

    public function confirmGoogle(PullContactFromGoogle $pull): void
    {
        abort_if($this->readonly, 403);

        $result = $pull->confirm($this->contact());
        $this->googleChanges = [];
        $this->dispatch('modal-close', name: 'google-pull-'.$this->contactId);

        if ($result['status'] !== 'done') {
            $this->googleNotice($result['status']);

            return;
        }

        $this->form->fillFrom($this->contact());
        $this->dispatch('contact-saved', contactId: $this->contactId);
    }

    private function googleNotice(string $status): void
    {
        $text = match ($status) {
            'same' => 'Já está igual ao Google.',
            'gone' => 'Este contato não está mais no Google.',
            default => 'Não foi possível falar com o Google agora. Nada foi alterado.',
        };

        Flux::toast(text: $text, duration: 6000);
    }

    /**
     * @param  array<string, array{0: mixed, 1: mixed}>  $changes
     * @return list<array{label: string, before: string, after: string}>
     */
    private function describeChanges(array $changes): array
    {
        $show = fn (mixed $value, string $field): string => match (true) {
            $field === 'birthday' && is_string($value) && $value !== '' => date('d/m/Y', (int) strtotime($value)),
            is_array($value) && $value !== [] => implode(', ', array_filter($value, 'is_string')),
            is_string($value) && $value !== '' => $value,
            default => '(vazio)',
        };

        $rows = [];

        foreach ($changes as $field => [$before, $after]) {
            $rows[] = ['label' => self::GOOGLE_LABELS[$field] ?? $field, 'before' => $show($before, $field), 'after' => $show($after, $field)];
        }

        return $rows;
    }

    public function resync(ResyncContact $resync): void
    {
        abort_if($this->readonly, 403);

        $resync($this->contact());
    }

    public function addTag(int $tagId, ContactTags $tags): void
    {
        abort_if($this->readonly, 403);

        $result = $tags->add($this->contact(), $tagId);

        if ($result === ContactTags::LIMIT) {
            $this->addError('tag', 'Limite de '.ContactTags::MAX_TAGS.' etiquetas por contato.');

            return;
        }

        if ($result === ContactTags::ADDED) {
            $this->resetErrorBag('tag');
            $this->dispatch('tags-changed');
        }
    }

    public function removeTag(int $tagId, ContactTags $tags): void
    {
        abort_if($this->readonly, 403);

        $this->moveChips = true;
        $result = $tags->remove($this->contact(), $tagId);
        $this->resetErrorBag('tag');

        if ($result['removed']) {
            $this->dispatch('tags-changed');
            $this->dispatch('tag-removed');

            if ($result['name'] !== null) {
                Flux::toast(text: 'Etiqueta «'.$result['name'].'» removida.', duration: 6000, action: [
                    'label' => 'Desfazer', 'event' => 'undo-contact-tag', 'params' => ['ownerId' => $this->contactId, 'tagId' => $tagId],
                ]);
            }
        }
    }

    /** O "Desfazer" do aviso de remoção (só age a ficha do próprio contato). Reaproveita as regras do `addTag`, inclusive o limite. */
    #[On('undo-contact-tag')]
    public function undoRemove(int $ownerId, int $tagId, ContactTags $tags): void
    {
        if ($ownerId === $this->contactId) {
            $this->moveChips = true;
            $this->addTag($tagId, $tags);
        }
    }

    public function addUrl(): void
    {
        if (count($this->form->urls) < ContactForm::MAX_URLS) {
            $this->form->urls[] = '';
        }
    }

    public function removeUrl(int $index): void
    {
        unset($this->form->urls[$index]);
        $this->form->urls = array_values($this->form->urls);
    }

    private function contact(): Contact
    {
        return Contact::query()->findOrFail($this->contactId);
    }

    /**
     * As duas fichas listam os atendimentos do contato com o status, então as duas ouvem `ticket.updated`.
     *
     * @return array<string, string>
     */
    public function getListeners(): array
    {
        return ['echo-private:inbox,.ticket.updated' => 'refresh'];
    }

    /**
     * Um ticket do contato mudou (`ticket.updated`) ou o websocket reconectou (`realtime-reconnected`, sem payload, que sempre relê):
     * a lista de atendimentos se atualiza, menos com o formulário aberto. Ticket de outro contato não redesenha.
     *
     * @param  array{ticket_id?: int|string, contact_id?: int|string|null}  $payload
     */
    #[On('realtime-reconnected')]
    public function refresh(array $payload = []): void
    {
        if ($this->editing || ! $this->touchesThisContact($payload)) {
            $this->skipRender();
        }
    }

    /**
     * Com `contact_id` no payload decide sem consultar; só um evento sem ele custa uma consulta.
     *
     * @param  array{ticket_id?: int|string, contact_id?: int|string|null}  $payload
     */
    private function touchesThisContact(array $payload): bool
    {
        if (array_key_exists('contact_id', $payload)) {
            return filter_var($payload['contact_id'], FILTER_VALIDATE_INT) === $this->contactId;
        }

        $ticketId = isset($payload['ticket_id']) ? filter_var($payload['ticket_id'], FILTER_VALIDATE_INT) : null;

        // Sem payload (reconexão) sempre relê; contato apagado a `render()` desenha vazio.
        return $ticketId === null
            || ($ticketId !== false && app(ContactCardData::class)->hasTicket($this->contactId, $ticketId));
    }

    /**
     * O contato mudou por fora (outra aba, agenda, Google): a ficha relê, menos a de outro contato ou com o formulário aberto.
     *
     * @param  array{contact_id?: int}  $payload
     */
    #[On('echo-private:inbox,.contact.updated')]
    public function contactUpdated(array $payload = []): void
    {
        // Contato apagado (o lid mesclado ao telefone): nada a reler.
        $contact = ($payload['contact_id'] ?? null) === $this->contactId && ! $this->editing ? Contact::query()->find($this->contactId) : null;

        if ($contact === null) {
            $this->skipRender();

            return;
        }

        $this->form->fillFrom($contact);
    }

    /** Uma etiqueta foi renomeada ou apagada em Configurações: as etiquetas da ficha se releem. Com o formulário aberto a ficha não redesenha: as etiquetas ficam como estavam até salvar ou cancelar. */
    #[On('echo-private:inbox,.tags.changed')]
    public function tagsChanged(): void
    {
        if ($this->editing) {
            $this->skipRender();
        }
    }

    public function render(ContactCardData $data): View|string
    {
        $contact = Contact::query()->find($this->contactId);

        // Contato apagado com a ficha aberta (o lid mesclado ao telefone): a ficha fica vazia em vez de dar 404.
        if ($contact === null) {
            return '<div></div>';
        }

        $user = auth()->user();
        assert($user instanceof User);

        if (! $this->moveChips) {
            $this->skipTransition();
        }

        return view('livewire.contacts.contact-card', ['contact' => $contact] + $data->for($contact, $this->currentTicketId, $user, $this->compact, $this->readonly));
    }
}
