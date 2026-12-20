<?php

namespace App\Console\Commands;

use App\Models\BotSession;
use App\Services\Bot\BotEngine;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

class ExpireBotSessionsCommand extends Command
{
    /** Ajuste fino: quantas sessões vêm do banco por vez; o resultado não depende disto. */
    private const CHUNK = 100;

    /** Só cobre um processo que morra com a trava na mão; no caminho normal ela é solta logo depois. */
    private const LOCK_SECONDS = 120;

    protected $signature = 'app:expire-bot-sessions';

    protected $description = 'Encaminha à fila padrão os clientes que ficaram sem responder ao bot além do prazo';

    public function handle(BotEngine $engine): int
    {
        $done = 0;

        // Por id (e não por página): cada sessão tratada sai do filtro, e a paginação por deslocamento pularia as seguintes.
        BotSession::query()->active()->where('expires_at', '<=', now())->lazyById(self::CHUNK)->each(function (BotSession $session) use ($engine, &$done): void {
            // Não corre contra uma resposta que o job do bot está processando agora.
            $lock = Cache::lock('bot-ticket-'.$session->ticket_id, self::LOCK_SECONDS);

            if (! $lock->get()) {
                return;
            }

            try {
                $engine->handoff($session, 'timeout');
                $done++;
            } catch (Throwable $exception) {
                // Uma sessão quebrada não segura as seguintes; ela volta na próxima rodada.
                report($exception);
            }

            $lock->release();
        });

        $this->info("Sessões encaminhadas por silêncio: {$done}");

        return self::SUCCESS;
    }
}
