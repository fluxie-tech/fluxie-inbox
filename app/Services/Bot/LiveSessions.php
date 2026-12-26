<?php

namespace App\Services\Bot;

use App\Enums\TicketStatus;
use App\Models\BotSession;
use App\Models\Contact;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\WorkflowVersion;
use App\Services\Bot\Effects\LiveEffects;
use App\Services\Bot\Flow\FlowGraph;
use Illuminate\Support\Facades\DB;

/** Monta a execução de produção do bot: abre a sessão de um ticket, retoma a que já existe e libera o ticket sem workflow. */
final class LiveSessions
{
    /** Prazo da sessão até o primeiro bloco que espera: se a execução morrer antes (job estourou o tempo), a expiração a leva à fila. */
    private const START_MINUTES = 10;

    /** Nulo se o ticket já não está na triagem (a fusão de contatos o encerrou entre a leitura do job e aqui): sem sessão, sem fluxo. */
    public function start(BotEngine $engine, Ticket $ticket, WorkflowVersion $version): ?BotRun
    {
        $flow = FlowGraph::fromArray($version->graph);

        // Transação curta, só para criar a sessão: contato e depois ticket, a ordem da fusão (`MergeLidContact`). Ainda não há sessão para travar.
        $session = DB::transaction(function () use ($ticket, $version, $flow): ?BotSession {
            Contact::query()->whereKey($ticket->contact_id)->lock('for no key update')->first();

            if (Ticket::query()->whereKey($ticket->id)->lockForUpdate()->first(['status'])?->status !== TicketStatus::PENDENTE) {
                return null;
            }

            $session = BotSession::create([
                'ticket_id' => $ticket->id,
                'workflow_version_id' => $version->id,
                'node_id' => $flow->start(),
                'vars' => [],
                'state' => BotSession::ACTIVE,
                'expires_at' => now()->addMinutes(self::START_MINUTES),
            ]);
            TicketEvent::create(['ticket_id' => $ticket->id, 'type' => 'bot_started', 'payload' => ['workflow_version_id' => $version->id]]);

            return $session;
        });

        if ($session === null) {
            return null;
        }

        return new BotRun($engine, $session, $flow, new LiveEffects($ticket));
    }

    public function resume(BotEngine $engine, BotSession $session): BotRun
    {
        return new BotRun(
            $engine,
            $session,
            FlowGraph::fromArray($session->version()->firstOrFail()->graph),
            new LiveEffects($session->ticket()->firstOrFail()),
        );
    }

    /** O canal deixou de ter workflow antes de a conversa começar: o ticket vai direto à fila geral. */
    public function release(Ticket $ticket): void
    {
        (new LiveEffects($ticket))->enterQueue(null, null);
        TicketEvent::create(['ticket_id' => $ticket->id, 'type' => 'bot_handoff', 'payload' => ['reason' => 'sem_workflow']]);
    }

    /**
     * Só o pendente tem bot vivo, e nada devolve um ticket a pendente. Quem criar uma reabertura para pendente revisa esta trava.
     */
    public static function lock(int $ticketId, bool $pending): void
    {
        if ($pending) {
            BotSession::query()->where('ticket_id', $ticketId)->lockForUpdate()->first();
        }
    }

    /** A equipe tirou o ticket da triagem: as sessões ativas dele acabam e a trilha ganha o `bot_ended_by_team` (só se havia sessão). */
    public static function abandonByTeam(int $ticketId): void
    {
        $ended = BotSession::query()->where('ticket_id', $ticketId)->active()->update(['state' => BotSession::ABANDONED, 'waiting' => null, 'expires_at' => null, 'updated_at' => now()]);

        if ($ended > 0) {
            TicketEvent::create(['ticket_id' => $ticketId, 'type' => 'bot_ended_by_team']);
        }
    }
}
