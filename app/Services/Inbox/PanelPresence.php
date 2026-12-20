<?php

namespace App\Services\Inbox;

use App\Models\Channel;
use App\Models\Ticket;
use App\Services\Waha\WahaClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

use function Illuminate\Support\defer;
use function is_numeric;

/**
 * "Digitando…" e "gravando áudio…" do atendente no painel. Roda na ação do Livewire, que enfileira as ações do componente: o aviso
 * ao WAHA sai depois da resposta, senão a troca de conversa esperava o WAHA voltar. Autorização e limite ficam em quem chama.
 */
class PanelPresence
{
    /** Depois da resposta, mas ainda num worker do PHP-FPM: um WAHA lento não pode prendê-lo por 15 s. */
    private const TIMEOUT_SECONDS = 3;

    /** Quanto tempo os avisos do painel ficam de fora depois de o WAHA não responder a tempo. */
    private const SLOW_PAUSE_SECONDS = 30;

    public function __construct(private readonly Presence $presence) {}

    public function announce(Ticket $ticket, bool $on, bool $recording): void
    {
        $channel = $ticket->channel()->firstOrFail();
        $contact = $ticket->contact()->firstOrFail();

        if (! $channel->isConnected()) {
            return;
        }

        $chatId = $contact->chatId();

        // Antes do WAHA: o envio do próprio atendente, logo atrás na fila, já acha a conversa humana; o `offline` pendente perde a vez.
        $on ? $this->presence->humanActive($channel, $chatId) : $this->presence->scheduleOffline($channel);

        // Só o aviso mais novo da conversa vai ao WAHA: um "digitando" atrasado não chega depois do "parou".
        $sequence = "presence-panel-seq:{$ticket->id}";
        Cache::add($sequence, 0, now()->addDay());
        $mine = Cache::increment($sequence);

        defer(function () use ($channel, $chatId, $on, $recording, $sequence, $mine): void {
            $latest = Cache::get($sequence); // o Redis devolve o inteiro como texto

            if (is_numeric($latest) && (int) $latest === $mine) {
                $this->send($channel, $chatId, $on, $recording);
            }
        });
    }

    /** `online` antes do "digitando", como na sequência do WAHA; melhor esforço, como o resto da presença. */
    private function send(Channel $channel, string $chatId, bool $on, bool $recording): void
    {
        $slow = "presence-panel-slow:{$channel->id}";

        // WAHA lento há pouco: o aviso fica de fora, senão cada atendente digitando prende workers do PHP-FPM.
        if (Cache::has($slow)) {
            return;
        }

        $client = new WahaClient($channel, self::TIMEOUT_SECONDS);
        $online = $this->presence->onlineKey($channel->id);
        $goOnline = $on && ! $recording && Cache::add($online, true, Presence::ONLINE_WINDOW_SECONDS);
        $state = $recording ? 'recording' : 'typing';

        try {
            if ($goOnline) {
                $client->setPresence('online');
            }

            $client->setPresence($on ? $state : 'paused', $chatId);
        } catch (ConnectionException $e) {
            // Sem resposta a tempo: o WAHA costuma aplicar mesmo assim, então o `online` fica marcado.
            Cache::put($slow, true, now()->addSeconds(self::SLOW_PAUSE_SECONDS));
            Log::warning('Presença do painel sem resposta do WAHA; avisos pausados', ['canal' => $channel->id, 'erro' => $e->getMessage()]);
        } catch (Throwable $e) {
            if ($goOnline) {
                Cache::forget($online); // não deu certo: o próximo aviso tenta de novo
            }

            Log::warning('Presença do painel falhou e foi ignorada', ['erro' => $e->getMessage()]);
        }
    }
}
