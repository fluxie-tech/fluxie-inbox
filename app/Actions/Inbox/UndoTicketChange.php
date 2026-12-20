<?php

namespace App\Actions\Inbox;

use App\Enums\ClosedReason;
use App\Enums\TicketStatus;
use App\Events\TicketUpdated;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\TicketNote;
use App\Models\User;
use App\Services\Inbox\RoutingLocks;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

use function array_key_exists;
use function in_array;
use function is_array;
use function is_int;
use function is_string;

class UndoTicketChange
{
    /** O aviso some em 6 s, mas pausa com mouse ou foco sobre ele: o prazo cobre essa pausa. Quem protege de verdade é a recusa por evento, mensagem ou nota posterior. */
    public const WINDOW_SECONDS = 60;

    /**
     * Desfaz a transferência, a reatribuição ou o encerramento que `$event` registrou, devolvendo ao ticket o retrato de antes
     * (`payload.before`). Falso quer dizer recusado, sem mudar nada: só vale para quem fez, nos primeiros segundos e enquanto nada
     * aconteceu depois (outro evento, outra mensagem do contato ou nossa). Ação feita na triagem da Automação não se desfaz.
     */
    public function __invoke(TicketEvent $event, User $by): bool
    {
        $before = $event->payload['before'] ?? null;

        if (! is_array($before) || ! $this->allowed($event, $by, $before)) {
            return false;
        }

        $current = Ticket::query()->find($event->ticket_id, ['contact_id', 'channel_id']);

        if ($current === null) {
            return false;
        }

        $undone = DB::transaction(fn (): bool => $this->restore($event, $by, $before, $current));

        if ($undone) {
            TicketUpdated::dispatch(Ticket::query()->findOrFail($event->ticket_id));
        }

        return $undone;
    }

    /**
     * Dentro da transação: confere o estado atual com as travas na ordem certa e restaura o retrato.
     *
     * @param  array<mixed>  $before
     */
    private function restore(TicketEvent $event, User $by, array $before, Ticket $current): bool
    {
        // Ordem de travas: abertura do par (como a ingestão), setor (como o DeleteSector), ticket. Outra ordem faz deadlock.
        if ($event->type === 'closed') {
            RoutingLocks::opening($current->contact_id, $current->channel_id);
        }

        $sectorId = $this->int($before, 'sector_id');

        if ($sectorId !== null && ! $this->sectorReceives($sectorId)) {
            return false;
        }

        $ticket = Ticket::query()->whereKey($event->ticket_id)->lockForUpdate()->first();

        if ($ticket === null || ! $this->untouched($event, $ticket, $before) || ! $this->canRestore($event, $ticket, $before)) {
            return false;
        }

        $ticket->forceFill($this->restored($before))->save();
        TicketEvent::create([
            'ticket_id' => $ticket->id,
            'type' => $event->type === 'closed' ? 'close_undone' : 'transfer_undone',
            'actor_user_id' => $by->id,
            'payload' => ['undone_event_id' => $event->id],
        ]);

        return true;
    }

    /**
     * As recusas que não dependem do banco: tipo com retrato, quem fez, o prazo e a ação que não foi feita na triagem.
     *
     * @param  array<mixed>  $before
     */
    private function allowed(TicketEvent $event, User $by, array $before): bool
    {
        return in_array($event->type, ['transferred', 'reassigned', 'closed'], true)
            && $event->actor_user_id !== null && $event->actor_user_id === $by->id && $by->active
            && ! $event->created_at->addSeconds(self::WINDOW_SECONDS)->isPast()
            && ($before['status'] ?? null) !== TicketStatus::PENDENTE->value;
    }

    /** O setor de origem ainda existe (apagado não conta) e recebe tickets; lido com a trava compartilhada que segura o DeleteSector. */
    private function sectorReceives(int $id): bool
    {
        return RoutingLocks::receivingSector($id) !== null;
    }

    /**
     * Nada mexeu no ticket depois da ação: nenhum evento novo, nenhuma nota interna, nenhuma mensagem do par contato e canal além da última do retrato,
     * e o ticket está onde o evento o deixou. Nulo nunca casa com nulo: sem mensagem no retrato, qualquer mensagem nova recusa.
     *
     * @param  array<mixed>  $before
     */
    private function untouched(TicketEvent $event, Ticket $ticket, array $before): bool
    {
        if (TicketEvent::query()->where('ticket_id', $ticket->id)->where('id', '>', $event->id)->exists()) {
            return false;
        }

        // A nota interna não grava evento: a de quem recebeu o ticket depois da ação também conta como "outra pessoa mexeu".
        if (TicketNote::query()->where('ticket_id', $ticket->id)->where('created_at', '>=', $event->created_at)->exists()) {
            return false;
        }

        $lastMessageId = $this->int($before, 'last_message_id');
        $messages = Message::query()->where('contact_id', $ticket->contact_id)->where('channel_id', $ticket->channel_id)
            ->when($lastMessageId !== null, fn ($query) => $query->where('id', '>', $lastMessageId));

        if ($messages->exists()) {
            return false;
        }

        if ($event->type === 'closed') {
            return $ticket->status === TicketStatus::ENCERRADO;
        }

        $payload = $event->payload ?? [];
        $owner = $payload['to_user'] ?? null;

        return $ticket->status === ($owner === null ? TicketStatus::AGUARDANDO : TicketStatus::EM_ATENDIMENTO)
            && $ticket->sector_id === ($payload['to_sector'] ?? $this->int($before, 'sector_id'))
            && $ticket->assigned_user_id === $owner;
    }

    /**
     * @param  array<mixed>  $before
     */
    private function canRestore(TicketEvent $event, Ticket $ticket, array $before): bool
    {
        $owner = $this->int($before, 'assigned_user_id');

        if ($owner !== null && ! User::query()->whereKey($owner)->where('active', true)->exists()) {
            return false;
        }

        // Reabrir não pode colidir com outro ticket aberto do mesmo contato e canal.
        return $event->type !== 'closed' || ! Ticket::query()
            ->where('contact_id', $ticket->contact_id)->where('channel_id', $ticket->channel_id)
            ->where('status', '<>', TicketStatus::ENCERRADO->value)->where('id', '<>', $ticket->id)->exists();
    }

    /**
     * Só as colunas do retrato, nada além delas.
     *
     * @param  array<mixed>  $before
     * @return array<string, mixed>
     */
    private function restored(array $before): array
    {
        $columns = [
            'status' => TicketStatus::from($this->text($before, 'status') ?? ''),
            'sector_id' => $this->int($before, 'sector_id'),
            'assigned_user_id' => $this->int($before, 'assigned_user_id'),
        ];

        if (array_key_exists('closed_at', $before)) {
            $closedAt = $this->text($before, 'closed_at');
            $closedReason = $this->text($before, 'closed_reason');
            $pausedAt = $this->text($before, 'auto_close_paused_at');

            $columns += [
                'closed_at' => $closedAt === null ? null : Carbon::parse($closedAt),
                'closed_reason' => $closedReason === null ? null : ClosedReason::from($closedReason),
                'close_reason_id' => $this->int($before, 'close_reason_id'),
                'close_summary' => $this->text($before, 'close_summary'),
                'auto_close_paused_at' => $pausedAt === null ? null : Carbon::parse($pausedAt),
            ];
        }

        return $columns;
    }

    /** @param  array<mixed>  $data */
    private function int(array $data, string $key): ?int
    {
        return is_int($data[$key] ?? null) ? $data[$key] : null;
    }

    /** @param  array<mixed>  $data */
    private function text(array $data, string $key): ?string
    {
        return is_string($data[$key] ?? null) ? $data[$key] : null;
    }
}
