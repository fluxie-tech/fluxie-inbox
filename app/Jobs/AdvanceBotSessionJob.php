<?php

namespace App\Jobs;

use App\Services\Bot\BotEntry;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/**
 * Avança a conversa do bot com a mensagem do cliente. Uma execução por ticket por vez (lock), na fila `bot`: o bloco Esperar dorme
 * dentro do job, e na fila de entrada seguraria o recebimento de todos os canais.
 */
class AdvanceBotSessionJob implements ShouldQueue
{
    use Queueable;

    /**
     * Sem limite de tentativas: cada `release` por lock ocupado conta uma, e o lock de um job morto dura até 120 s (com 6 a
     * mensagem ia para failed_jobs em ~18 s). Erro de verdade falha na terceira; o tempo é contado de cada execução, não da fila.
     */
    public int $tries = 0;

    public int $maxExceptions = 3;

    /** As esperas de uma execução somam no máximo 60 s (`EsperarNode::MAX_TOTAL_SECONDS`); o resto é envio. */
    public int $timeout = 120;

    /** Passou do tempo: falha em vez de rodar de novo, o que repetiria ao cliente as mensagens já enviadas. */
    public bool $failOnTimeout = true;

    public function __construct(public readonly int $ticketId, public readonly int $messageId)
    {
        $this->onQueue('bot');
    }

    public function handle(BotEntry $entry): void
    {
        $lock = Cache::lock('bot-ticket-'.$this->ticketId, 120);

        // Outra execução do mesmo ticket em andamento: espera a vez em vez de rodar em paralelo.
        if (! $lock->get()) {
            $this->release(3);

            return;
        }

        try {
            $entry->advance($this->ticketId, $this->messageId);
        } finally {
            $lock->release();
        }
    }
}
