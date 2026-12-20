<?php

namespace App\Livewire\Contacts;

use App\Actions\Contacts\ChangeContactPhone;
use App\Models\Contact;
use App\Models\User;
use App\Support\PhoneFormat;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

use function assert;

/** Número de WhatsApp da ficha com a correção (só administrador e supervisor; a ficha de histórico não corrige). */
class ContactPhone extends Component
{
    #[Locked]
    public int $contactId;

    #[Locked]
    public bool $readonly = false;

    public bool $changingPhone = false;

    public string $phone = '';

    public function mount(int $contactId, bool $readonly = false): void
    {
        $this->contactId = $contactId;
        $this->readonly = $readonly;
    }

    public function startPhone(): void
    {
        $this->phone = PhoneFormat::display($this->editable()->wa_id);
        $this->changingPhone = true;
        $this->resetErrorBag('phone');
    }

    public function cancelPhone(): void
    {
        $this->changingPhone = false;
        $this->resetErrorBag('phone');
    }

    /** A recusa da ação (ValidationException no campo `phone`) o Livewire põe no campo; o sucesso fecha a edição e avisa a ficha. */
    public function changePhone(ChangeContactPhone $change): void
    {
        $contact = $this->editable();
        $user = auth()->user();
        assert($user instanceof User);
        $change($user, $contact, $this->phone);

        $this->changingPhone = false;
        $this->dispatch('contact-saved', contactId: $this->contactId);
        $this->dispatch('contact-phone-saved');
    }

    /**
     * O contato mudou por fora (outra aba, agenda, Google): o número se relê, menos com o campo aberto ou se o aviso é de outro contato.
     *
     * @param  array{contact_id?: int}  $payload
     */
    #[On('echo-private:inbox,.contact.updated')]
    public function contactUpdated(array $payload = []): void
    {
        if ($this->changingPhone || ($payload['contact_id'] ?? null) !== $this->contactId) {
            $this->skipRender();
        }
    }

    /** O contato, só para quem pode trocar o número dele; ficha de leitura não troca nada. */
    private function editable(): Contact
    {
        $contact = Contact::query()->findOrFail($this->contactId);
        abort_if($this->readonly || Gate::denies('updatePhone', $contact), 403);

        return $contact;
    }

    public function render(): View|string
    {
        $contact = Contact::query()->find($this->contactId);

        return $contact === null ? '<div></div>' : view('livewire.contacts.contact-phone', ['contact' => $contact]);
    }
}
