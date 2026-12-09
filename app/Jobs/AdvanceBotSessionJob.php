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
     * Cada `release(3)` por lock ocupado gasta uma tentativa, e o lock de um job morto dura até 120 s: 50 cobrem a espera (com 6 a
     * mensagem ia para failed_jobs em ~18 s). Finito porque um worker morto (memória, kill) não conta como exceção e o job voltaria
     * sempre. Erro de verdade falha na terceira (`maxExceptions`). Não é `retryUntil`: ele conta o tempo desde a entrada na fila.
     */
    public int $tries = 50;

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
