<?php

namespace App\Livewire\History;

use App\Enums\TicketStatus;
use App\Models\Channel;
use App\Models\CloseReason;
use App\Models\Contact;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\HistorySearch;
use App\Services\Inbox\HistoryTicketView;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Busca e leitura dos tickets encerrados que o usuário pode ver. Só leitura: nada aqui altera ticket.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") o acoplamento vem da tela (filtros, tipos do Eloquent e serviços da leitura)
 */
#[Title('Histórico')]
#[Layout('layouts::inbox')]
class Index extends Component
{
    use WithPagination;

    private const PER_PAGE = 25;

    private const DEFAULT_DAYS = 30;

    #[Url(as: 'q')]
    public string $q = '';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Url]
    public ?int $sectorId = null;

    #[Url]
    public ?int $userId = null;

    #[Url]
    public string $outcome = '';

    #[Url]
    public ?int $contactId = null;

    #[Url]
    public ?int $ticketId = null;

    /** O `De` padrão, fixado na abertura da tela (virar o dia com ela aberta não faz o padrão parecer um filtro). Vazio quando há contato. */
    #[Locked]
    public string $defaultFrom = '';

    /**
     * Os contatos que a última renderização desenhou (a página da lista). Um contato renomeado para fora do filtro já não está no
     * resultado, mas a linha velha ainda está na tela: este conjunto diz que ela precisa sair.
     *
     * @var list<int>
     */
    #[Locked]
    public array $shownContactIds = [];

    public function mount(): void
    {
        // Vindo do "Ver todos" de um contato, o que interessa são os antigos: sem a janela padrão.
        $this->defaultFrom = $this->contactId === null
            ? now(config()->string('app.display_timezone'))->subDays(self::DEFAULT_DAYS)->toDateString()
            : '';

        if ($this->from === '') {
            $this->from = $this->defaultFrom;
        }
    }

    /** Volta os filtros do popover ao padrão: o período padrão e nenhuma data final, setor, motivo ou atendente. A busca e o contato filtrado ficam. */
    public function clearFilters(): void
    {
        $this->from = $this->defaultFrom;
        $this->reset('to', 'sectorId', 'outcome', 'userId');
        $this->resetPage();
    }

    /** Quantos filtros do popover estão fora do padrão (o `De` padrão não conta). */
    private function activeFilters(): int
    {
        return count(array_filter([
            $this->from !== $this->defaultFrom,
            $this->to !== '',
            $this->sectorId !== null,
            $this->userId !== null,
            $this->closeReasonId() !== null,
        ]));
    }

    /** Só id vale: a URL antiga com o slug do desfecho (`resolvido`) abre sem filtro. */
    private function closeReasonId(): ?int
    {
        return ctype_digit($this->outcome) ? (int) $this->outcome : null;
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['q', 'from', 'to', 'sectorId', 'userId', 'outcome', 'contactId'], true)) {
            $this->resetPage();
        }
    }

    public function select(int $ticketId): void
    {
        $ticket = Ticket::query()->findOrFail($ticketId);

        $this->authorize('view', $ticket);
        abort_unless($ticket->status === TicketStatus::ENCERRADO, 404);

        $this->ticketId = $ticket->id;
    }

    /**
     * O websocket avisou que algo mudou: a lista relê o banco; filtros e página (na URL) ficam como estão. Ticket que não é o
     * aberto nem está no resultado filtrado não redesenha; sem `ticket_id` (contato, reconexão) relê sempre.
     *
     * @param  array{ticket_id?: int|string}  $payload
     */
    #[On('echo-private:inbox,.ticket.updated')]
    #[On('realtime-reconnected')]
    public function refresh(array $payload = []): void
    {
        $id = $payload['ticket_id'] ?? null;

        if ($id === null) {
            return;
        }

        $ticketId = filter_var($id, FILTER_VALIDATE_INT);

        // Ticket encerrado nunca sai do resultado filtrado (não há reabertura: `OpenTicketByAgent` cria ticket novo), então ignorar o de fora não deixa linha velha.

        if ($ticketId === false || ($ticketId !== $this->ticketId && ! $this->results()->whereKey($ticketId)->exists())) {
            $this->skipRender();
        }
    }

    /**
     * Nome do contato mudou: só relê se ele tem ticket no resultado filtrado.
     *
     * @param  array{contact_id?: int|string}  $payload
     */
    #[On('echo-private:inbox,.contact.updated')]
    public function contactUpdated(array $payload = []): void
    {
        $contactId = filter_var($payload['contact_id'] ?? null, FILTER_VALIDATE_INT);

        if ($contactId === false || ! $this->showsContact($contactId)) {
            $this->skipRender();
        }
    }

    /** Está na tela agora (a página desenhada), é o ticket aberto, o contato do filtro, ou passou a entrar no resultado. */
    private function showsContact(int $contactId): bool
    {
        return in_array($contactId, $this->shownContactIds, true)
            || $contactId === $this->contactId
            // O `select` já autorizou o ticket aberto: a checagem só decide se redesenha, sem escopo de leitura.
            || ($this->ticketId !== null && Ticket::query()->whereKey($this->ticketId)->where('contact_id', $contactId)->exists())
            || $this->results()->where('contact_id', $contactId)->exists();
    }

    /** @return Builder<Ticket> */
    private function results(): Builder
    {
        $user = auth()->user();
        assert($user instanceof User);

        return (new HistorySearch)
            ->query($user, $this->q, $this->from ?: null, $this->to ?: null, $this->sectorId, $this->userId, $this->closeReasonId(), $this->contactId);
    }

    public function render(HistoryTicketView $ticketView): View
    {
        // Trocar de ticket, filtrar ou paginar troca a lista inteira: sem animação (as bolhas passariam por cima do cabeçalho).
        $this->skipTransition();

        $user = auth()->user();
        assert($user instanceof User);

        $tickets = $this->results()
            ->with(['contact.tags', 'sector', 'assignee', 'closeReason'])
            ->simplePaginate(self::PER_PAGE);
        $this->shownContactIds = array_values(array_unique($tickets->getCollection()->map(fn (Ticket $ticket): int => (int) $ticket->contact_id)->all()));

        return view('livewire.history.index', [
            'activeFilters' => $this->activeFilters(),
            'showChannel' => Channel::showsNumberInHeader(),
            'tickets' => $tickets,
            ...$ticketView->for($user, $this->ticketId),
            // Setor apagado que já teve ticket continua filtrável; o que nunca teve não polui a lista.
            'sectors' => Sector::withTrashed()
                ->where(fn ($query) => $query->whereNull('deleted_at')->orWhereIn('id', Ticket::query()->select('sector_id')->whereNotNull('sector_id')))
                ->orderBy('name')->get(['id', 'name', 'deleted_at']),
            'agents' => $user->canSeeAllSectors() ? User::query()->orderBy('name')->get(['id', 'name']) : null,
            'outcomes' => CloseReason::query()->ordered()->get(),
            'filteredContact' => $this->contactId === null ? null : Contact::query()->find($this->contactId)?->label(),
        ]);
    }
}
