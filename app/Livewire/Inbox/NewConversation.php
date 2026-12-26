<?php

namespace App\Livewire\Inbox;

use App\Actions\Inbox\ResolveTypedContact;
use App\Actions\Inbox\StartConversation;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Sector;
use App\Models\User;
use App\Services\Inbox\ConversationHandoff;
use App\Services\Inbox\ConversationNotStarted;
use App\Services\Inbox\NewConversationChoices;
use App\Services\Inbox\TicketLookup;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

use function assert;
use function intval;
use function is_numeric;
use function mb_strlen;
use function mb_substr;
use function trim;

/** A janela "Nova conversa": aberta pelo evento `start-conversation` (Fila, Contatos, ficha e cartão de contato recebido). */
class NewConversation extends Component
{
    private const SEARCH_MAX = 100;

    public ?int $contactId = null;

    public string $search = '';

    /** Conta os envios: a wire:key do erro do telefone muda só a cada envio, não a cada render (o leitor de tela não ouve o mesmo erro de novo). */
    public int $attempt = 0;

    public string $phone = '';

    public string $name = '';

    // int|string: o select manda texto (e a opção vazia pode mandar "null"); updatedChannelId/updatedSectorId normalizam para int ou nulo.
    public int|string|null $channelId = null;

    public int|string|null $sectorId = null;

    public string $text = '';

    /** Por que a conversa não começou (a mensagem vem da ação, pronta para a tela). */
    public ?string $failure = null;

    #[On('start-conversation')]
    public function open(?int $contactId = null, string $phone = ''): void
    {
        $this->reset('search', 'phone', 'name', 'text', 'failure', 'channelId', 'sectorId');
        $this->resetErrorBag();
        $this->contactId = null;

        if ($contactId !== null) {
            $open = $this->choices()->openTicket($this->user(), $contactId);

            // Já há conversa aberta que o usuário vê: não faz sentido pedir canal, setor e mensagem; leva direto a ela.
            if ($open !== null) {
                ConversationHandoff::flashExisting($this->user(), $open, Contact::query()->findOrFail($contactId), '');
                $this->redirectRoute('inbox', ['ticket' => $open->id]);

                return;
            }

            $this->pick($contactId);
            $this->dispatch('modal-show', name: 'new-conversation');

            return;
        }

        // Telefone vindo do navegador (paleta Ctrl+K): só vale sem contato escolhido e com o teto do campo.
        $this->phone = mb_substr(trim($phone), 0, 32);
        $this->preselect(null);
        $this->dispatch('modal-show', name: 'new-conversation');
    }

    /** Uma etiqueta foi renomeada ou apagada em Configurações: os contatos da busca se releem. */
    #[On('echo-private:inbox,.tags.changed')]
    public function tagsChanged(): void
    {
        // Sem contato escolhido e com busca curta a janela não desenha contato algum, logo nenhuma etiqueta.
        // Espelha a regra de NewConversationChoices::forView (contato nulo e busca >= 2); as duas mudam juntas.
        if ($this->contactId === null && mb_strlen(trim($this->search)) < 2) {
            $this->skipRender();
        }
    }

    /** Campo da busca com teto: texto colado além do limite é cortado no servidor. */
    public function updatedSearch(): void
    {
        $this->search = mb_substr($this->search, 0, self::SEARCH_MAX);
    }

    public function updatedChannelId(): void
    {
        $this->channelId = $this->asId($this->channelId);
        $this->resetValidation('channelId');
    }

    public function updatedSectorId(): void
    {
        $this->sectorId = $this->asId($this->sectorId);
        $this->resetValidation('sectorId');
    }

    private function asId(int|string|null $value): ?int
    {
        return is_numeric($value) ? intval($value) : null;
    }

    public function pick(int $id): void
    {
        $contact = Contact::query()->findOrFail($id);

        $this->contactId = $contact->id;
        $this->search = '';
        $this->preselect($contact);
    }

    public function clearContact(): void
    {
        $this->contactId = null;
    }

    public function submit(StartConversation $start, ResolveTypedContact $typed): void
    {
        $this->attempt++;
        $this->failure = null;

        $this->validate(
            // Nome e telefone com o teto da tela de Contatos (a coluna `name` tem 120).
            ['channelId' => ['required', 'integer'], 'sectorId' => ['required', 'integer'], 'text' => ['required', 'string', 'max:'.StartConversation::TEXT_LIMIT], 'name' => ['string', 'max:120'], 'phone' => ['string', 'max:32']],
            ['channelId.required' => 'Escolha o canal.', 'sectorId.required' => 'Escolha o setor.', 'text.required' => 'Escreva a primeira mensagem.', 'text.max' => 'A mensagem passa de '.StartConversation::TEXT_LIMIT.' caracteres.', 'name.max' => 'O nome passa de 120 caracteres.', 'phone.max' => 'O telefone passa de 32 caracteres.'],
        );

        $channel = Channel::query()->findOrFail($this->asId($this->channelId));
        $sector = Sector::query()->findOrFail($this->asId($this->sectorId));

        try {
            $contact = $this->contactId !== null ? Contact::query()->findOrFail($this->contactId) : $this->typedContact($typed, $channel);

            if ($contact === null) {
                return;
            }

            $result = $start($this->user(), $contact, $channel, $sector, $this->text);
        } catch (ConversationNotStarted $e) {
            $this->failure = $e->getMessage();

            return;
        }

        if (! $result['created']) {
            // Quem não pode responder a esse ticket não perde o texto em silêncio: a janela fica aberta com ele e o aviso.
            if (! $this->user()->can('reply', $result['ticket'])) {
                $this->failure = ConversationHandoff::blocked($result['ticket'], app(TicketLookup::class)->canSee($this->user(), $result['ticket']->id));

                return;
            }

            ConversationHandoff::flashExisting($this->user(), $result['ticket'], $contact, $this->text);
        }

        $this->redirectRoute('inbox', ['ticket' => $result['ticket']->id]);
    }

    /** Janela fechada: o espaço adiado não ocupa célula na grade da Fila, como a raiz `absolute` da view; o marcador faz resources/js/new-conversation-replay.js guardar o pedido de abrir até a carga. */
    public function placeholder(): string
    {
        return '<div class="absolute" data-new-conversation-pending></div>';
    }

    public function render(): View
    {
        return view('livewire.inbox.new-conversation', $this->choices()->forView($this->user(), $this->contactId, $this->search));
    }

    /** Telefone digitado vira contato (ou o que já existia); telefone inválido vira erro do campo e devolve nulo. */
    private function typedContact(ResolveTypedContact $typed, Channel $channel): ?Contact
    {
        $result = $typed($this->phone, $this->name, $channel);

        if ($result['phoneError'] !== null) {
            $this->addError('phone', $result['phoneError']);
        }

        return $result['contact'];
    }

    /** Canal do ticket mais recente do contato (ou o único ativo) e o setor único do atendente já vêm preenchidos. */
    private function preselect(?Contact $contact): void
    {
        ['channelId' => $this->channelId, 'sectorId' => $this->sectorId] = $this->choices()->defaults($this->user(), $contact);
    }

    private function choices(): NewConversationChoices
    {
        return app(NewConversationChoices::class);
    }

    private function user(): User
    {
        $user = auth()->user();
        assert($user instanceof User);

        return $user;
    }
}
