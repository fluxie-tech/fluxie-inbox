<?php

namespace App\Jobs;

use App\Models\Channel;
use App\Models\Contact;
use App\Models\Ticket;
use App\Services\Inbox\ClientPresence;
use App\Services\Inbox\Presence;
use App\Services\Waha\WahaClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

use function assert;

/** Abre a janela de presença do cliente deste ticket: online, assinatura do chat e `offline` agendado. Melhor esforço. */
class SubscribeClientPresenceJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $ticketId)
    {
        $this->onQueue('realtime');
    }

    /** Só a mensagem do cliente abre a janela; o eco de uma mensagem nossa (`fromMe`) não. */
    public static function whenClientWrote(int $ticketId, bool $fromMe): void
    {
        if ($fromMe) {
            return;
        }

        // A mensagem chegou: o "digitando…" de antes acabou, sem esperar o TTL.
        app(ClientPresence::class)->clear($ticketId);
        self::dispatch($ticketId)->afterCommit();
    }

    public function handle(Presence $presence): void
    {
        $ticket = Ticket::query()->with(['channel', 'contact'])->find($this->ticketId);

        if ($ticket === null) {
            return;
        }

        // `channel_id` e `contact_id` são obrigatórios e apagam o ticket junto: com o ticket em mãos, os dois existem.
        $channel = $ticket->channel;
        $contact = $ticket->contact;
        assert($channel instanceof Channel && $contact instanceof Contact);

        $chatId = $contact->chatId();

        if ($channel->isConnected() && $chatId !== '') {
            $presence->openClientWindow(new WahaClient($channel), $channel, $chatId);
        }
    }
}
