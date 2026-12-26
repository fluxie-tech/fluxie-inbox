<?php

declare(strict_types=1);

namespace App\Livewire\History;

use App\Enums\TicketStatus;
use App\Models\Contact;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Inbox\ChannelNumber;
use App\Services\Inbox\HistoryResults;
use App\Services\Inbox\HistorySearch;
use App\Services\Inbox\HistoryTicketView;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

use function array_filter;
use function assert;
use function count;
use function ctype_digit;
use function filter_var;
use function in_array;

/**
 * Busca e leitura dos tickets encerrados que o usuário pode ver. Só leitura: nada aqui altera ticket.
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

    /** Preset do período (hoje, 7, 30 dias ou datas livres): só escolhe o `De`; a URL continua com `from` e `to`. */
    public string $period = '30';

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
     * @var array<int, int>
     */
    #[Locked]
    public array $shownContactIds = [];

    /**
     * Os tickets da página desenhada: um que foi reaberto deixa o resultado e a linha velha precisa sair.
     *
     * @var array<int, int>
     */
    #[Locked]
    public array $shownTicketIds = [];

    public function mount(): void
    {
        // Vindo do "Ver todos" de um contato, o que interessa são os antigos: sem a janela padrão.
        $this->defaultFrom = $this->contactId === null
            ? now(config()->string('app.display_timezone'))->subDays(self::DEFAULT_DAYS)->toDateString()
            : '';

        $this->dropInvalidDates();

        if ($this->from === '') {
            $this->from = $this->defaultFrom;
        }

        $this->period = $this->periodOfDates();
    }

    /** Só data que existe vale (e a partir do ano 1, que o banco aceita): a URL cortada ou digitada errado abre sem o filtro. */
    private function dropInvalidDates(): void
    {
        $this->from = $this->validDate($this->from);
        $this->to = $this->validDate($this->to);
    }

    private function validDate(string $date): string
    {
        return Validator::make(['date' => $date], ['date' => ['date_format:Y-m-d', 'after_or_equal:0001-01-01']])->passes() ? $date : '';
    }

    /** O preset que as datas da URL representam; qualquer outra combinação é "Personalizado". */
    private function periodOfDates(): string
    {
        if ($this->to !== '') {
            return 'custom';
        }

        $today = now(config()->string('app.display_timezone'));

        foreach (['hoje' => 0, '7' => 7, '30' => 30] as $period => $days) {
            if ($this->from === $today->copy()->subDays($days)->toDateString()) {
                return "{$period}";
            }
        }

        return 'custom';
    }

    public function updatedPeriod(): void
    {
        $days = ['hoje' => 0, '7' => 7, '30' => 30][$this->period] ?? null;

        if ($days === null) {
            $this->period = 'custom';

            return;
        }

        $this->from = now(config()->string('app.display_timezone'))->subDays($days)->toDateString();
        $this->to = '';
    }

    /** Volta os filtros do popover ao padrão: o período padrão e nenhuma data final, setor, motivo ou atendente. A busca e o contato filtrado ficam. */
    public function clearFilters(): void
    {
        $this->from = $this->defaultFrom;
        $this->reset('to', 'sectorId', 'outcome', 'userId');
        $this->period = $this->periodOfDates();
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

    /** Quantos dos filtros que ficam em "Mais filtros" (abaixo de `lg`) estão ativos: datas do "Personalizado", setor, atendente e motivo. */
    private function moreFilters(): int
    {
        return count(array_filter([
            $this->period === 'custom' && ($this->from !== $this->defaultFrom || $this->to !== ''),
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
        $this->dropInvalidDates();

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
    #[On('echo-private:inbox,.tags.changed')]
    public function refresh(array $payload = []): void
    {
        $id = $payload['ticket_id'] ?? null;

        if ($id === null) {
            return;
        }

        $ticketId = filter_var($id, FILTER_VALIDATE_INT);

        // Ticket que está na tela sempre relê (o reaberto sai do resultado); o de fora do resultado e fora da tela não muda nada.
        if ($ticketId === false || ($ticketId !== $this->ticketId && ! in_array($ticketId, $this->shownTicketIds, true) && ! $this->results()->hasTicket($ticketId))) {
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
            // `$ticketId` vem da URL sem passar pelo `select`: só vale o ticket que o usuário lê no Histórico.
            || ($this->ticketId !== null && Ticket::query()->inHistoryOf($this->reader())->whereKey($this->ticketId)->where('contact_id', $contactId)->exists())
            || $this->results()->hasContact($contactId);
    }

    private function reader(): User
    {
        $user = auth()->user();
        assert($user instanceof User);

        return $user;
    }

    private function results(): HistoryResults
    {
        return (new HistorySearch)
            ->results($this->reader(), $this->q, $this->from ?: null, $this->to ?: null, $this->sectorId, $this->userId, $this->closeReasonId(), $this->contactId);
    }

    public function render(HistoryTicketView $ticketView): View
    {
        // Trocar de ticket, filtrar ou paginar troca a lista inteira: sem animação (as bolhas passariam por cima do cabeçalho).
        $this->skipTransition();

        $user = auth()->user();
        assert($user instanceof User);

        $tickets = $this->results()->page(self::PER_PAGE);
        $this->shownTicketIds = $tickets->getCollection()->map(fn (Ticket $ticket): int => $ticket->id)->values()->all();
        $this->shownContactIds = $tickets->getCollection()->map(fn (Ticket $ticket): int => $ticket->contact_id)->unique()->values()->all();

        return view('livewire.history.index', [
            'activeFilters' => $this->activeFilters(),
            'moreFilters' => $this->moreFilters(),
            'showChannel' => ChannelNumber::isShown(),
            'tickets' => $tickets,
            ...$ticketView->for($user, $this->ticketId),
            ...(new HistorySearch)->filterChoices(),
            'agents' => $user->canSeeAllSectors() ? User::query()->orderBy('name')->get(['id', 'name']) : null,
            'filteredContact' => $this->contactId === null ? null : Contact::query()->find($this->contactId)?->label(),
        ]);
    }
}
