<?php

namespace App\Services\Inbox;

use App\Models\CloseReason;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use App\Support\AccentFold;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;

use function addcslashes;
use function mb_strlen;
use function trim;

/**
 * A consulta do histórico: tickets encerrados que o usuário pode ver, filtrados. O texto das mensagens só entra na busca
 * com {@see self::MIN_TEXT} caracteres ou mais (termo curto casa com tudo e o índice de trigramas não o atende).
 */
final class HistorySearch
{
    public const MIN_TEXT = 3;

    /**
     * `$from` e `$to` são datas `Y-m-d` de Brasília, inclusive nas duas pontas. O filtro de atendente só vale para quem vê
     * todos os setores.
     *
     * @return Builder<Ticket>
     */
    public function query(User $user, string $q = '', ?string $from = null, ?string $to = null, ?int $sectorId = null, ?int $userId = null, ?int $closeReasonId = null, ?int $contactId = null): Builder
    {
        $query = Ticket::query()->inHistoryOf($user);
        $q = trim($q);

        if ($q !== '') {
            $like = '%'.addcslashes($q, '%_\\').'%';

            $query->where(function (Builder $match) use ($q, $like): void {
                TicketTextSearch::apply($match, $q);

                if (mb_strlen($q) >= self::MIN_TEXT) {
                    $match->orWhereExists(fn (QueryBuilder $message) => $message->selectRaw('1')->from('messages')
                        ->whereColumn('messages.ticket_id', 'tickets.id')
                        ->whereRaw(AccentFold::sql('messages.body').' like '.AccentFold::sql('?'), [$like]));
                }
            });
        }

        $tz = config()->string('app.display_timezone');
        $appTz = config()->string('app.timezone');

        $query
            ->when($from !== null && $from !== '', fn (Builder $b) => $b->where('closed_at', '>=', CarbonImmutable::parse($from, $tz)->startOfDay()->setTimezone($appTz)))
            ->when($to !== null && $to !== '', fn (Builder $b) => $b->where('closed_at', '<=', CarbonImmutable::parse($to, $tz)->endOfDay()->setTimezone($appTz)))
            ->when($sectorId !== null, fn (Builder $b) => $b->where('sector_id', $sectorId))
            ->when($userId !== null && $user->canSeeAllSectors(), fn (Builder $b) => $b->where('assigned_user_id', $userId))
            ->when($contactId !== null, fn (Builder $b) => $b->where('contact_id', $contactId))
            ->when($closeReasonId !== null, fn (Builder $b) => $b->where('close_reason_id', $closeReasonId));

        return $query->orderByDesc('closed_at')->orderByDesc('tickets.id');
    }

    /**
     * Os setores e os motivos de encerramento que a tela oferece como filtro. Setor apagado que já teve ticket continua
     * filtrável; o que nunca teve não polui a lista.
     *
     * @return array{sectors: Collection<int, Sector>, outcomes: Collection<int, CloseReason>}
     */
    public function filterChoices(): array
    {
        return [
            'sectors' => Sector::withTrashed()
                ->where(fn ($query) => $query->whereNull('deleted_at')->orWhereExists(fn (QueryBuilder $tickets) => $tickets->selectRaw('1')->from('tickets')->whereColumn('tickets.sector_id', 'sectors.id')))
                ->orderBy('name')->get(['id', 'name', 'deleted_at']),
            'outcomes' => CloseReason::query()->ordered()->get(),
        ];
    }

    /** Os mesmos filtros de {@see self::query()}, no resultado que sabe paginar e responder se um ticket ou contato está nele. */
    public function results(User $user, string $q = '', ?string $from = null, ?string $to = null, ?int $sectorId = null, ?int $userId = null, ?int $closeReasonId = null, ?int $contactId = null): HistoryResults
    {
        return new HistoryResults($this->query($user, $q, $from, $to, $sectorId, $userId, $closeReasonId, $contactId));
    }
}
