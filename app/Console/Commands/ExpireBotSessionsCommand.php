<?php

namespace App\Console\Commands;

use App\Models\BotSession;
use App\Services\Bot\BotEngine;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

class ExpireBotSessionsCommand extends Command
{
    protected $signature = 'app:expire-bot-sessions';

    protected $description = 'Encaminha à fila padrão os clientes que ficaram sem responder ao bot além do prazo';

    public function handle(BotEngine $engine): int
    {
        $done = 0;

        // Por id (e não por página): cada sessão tratada sai do filtro, e a paginação por deslocamento pularia as seguintes.
        BotSession::query()->active()->where('expires_at', '<=', now())->lazyById(100)->each(function (BotSession $session) use ($engine, &$done): void {
            // Não corre contra uma resposta que o job do bot está processando agora; os 120 s só cobrem um processo que morra com a trava.
            $lock = Cache::lock('bot-ticket-'.$session->ticket_id, 120);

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
