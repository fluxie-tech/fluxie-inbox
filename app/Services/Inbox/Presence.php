<?php

namespace App\Services\Inbox;

use App\Enums\MessageOrigin;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Ticket;
use App\Services\Waha\WahaClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Presença humana ao responder: visto, digitando e, depois de um tempo sem envios, offline.
 * Tudo é melhor esforço: uma falha aqui vai para o log e nunca derruba o envio.
 */
class Presence
{
    private const LAST_SEEN_IDS = 20;

    /** Teto do "digitando" do bot: a fila `outbound` tem um processo só, e um bot lento atrasaria a resposta humana. */
    private const BOT_TYPING_CAP_MS = 3000;

    /** Quanto tempo vale "o bloco Esperar já mostrou o digitando" para a próxima mensagem do bot. */
    private const BOT_TYPED_SECONDS = 15;

    /** Quanto tempo a marca "atendente ativo" vale sem ser renovada (o navegador renova a cada poucos segundos). */
    private const HUMAN_ACTIVE_SECONDS = 10;

    /** Quanto tempo vale "a sessão já está online": o `offline` fecha a janela antes; isto é só a rede de segurança. */
    private const ONLINE_WINDOW_SECONDS = 300;

    /** O aviso do painel roda depois da resposta, mas ainda num worker do PHP-FPM: um WAHA lento não pode prendê-lo por 15 s. */
    private const PANEL_PRESENCE_TIMEOUT_SECONDS = 3;

    /** Quanto tempo os avisos do painel ficam de fora depois de o WAHA não responder a tempo. */
    private const PANEL_SLOW_PAUSE_SECONDS = 30;

    /** Um WAHA lento não pode segurar a fila por causa de um visto. */
    private const BOT_SEEN_TIMEOUT_SECONDS = 3;

    public function __construct(private readonly OfflineSchedule $offline) {}

    /** `$typing` falso (áudio): o cliente já viu "gravando…", então "digitando…" antes da voz seria incoerente. */
    public function before(WahaClient $client, Ticket $ticket, Contact $contact, string $text, bool $typing = true, MessageOrigin $origin = MessageOrigin::PAINEL): void
    {
        $chatId = $contact->chatId();
        $bot = $origin === MessageOrigin::BOT;
        $channel = ($ticket->relationLoaded('channel') ? $ticket->channel : null) ?? $ticket->channel()->firstOrFail();

        $this->ensureOnline($client, $channel);

        $this->attempt('visto', fn () => $this->markSeen($client, $ticket, $chatId, $bot ? self::BOT_SEEN_TIMEOUT_SECONDS : null));

        if ($typing) {
            $this->showTyping($client, $channel, $ticket, $chatId, $text, $bot);
        }
    }

    /** O "digitando…" antes do envio: espera artificial, ou nada quando o atendente já digitou de verdade ou o bot já esperou. */
    private function showTyping(WahaClient $client, Channel $channel, Ticket $ticket, string $chatId, string $text, bool $bot): void
    {
        // Atendente digitando ou gravando nesta conversa: o `paused` do bot apagaria o indicador dele.
        $humanActive = $this->isHumanActive($channel, $chatId);
        $botAlreadyTyped = $bot && Cache::pull('presence-typed:'.$ticket->id) !== null;

        if ($botAlreadyTyped || ($bot && $humanActive)) {
            return;
        }

        // Quem digitou de verdade já mostrou o "digitando…" pelo navegador: sem espera artificial, só encerra o indicador.
        if ($humanActive) {
            $this->attempt('parou de digitar', fn () => $client->stopTyping($chatId));

            return;
        }

        $this->attempt('digitando', function () use ($client, $chatId, $text, $bot): void {
            $client->startTyping($chatId);
            Sleep::for($bot ? TypingDelay::milliseconds($text, self::BOT_TYPING_CAP_MS) : TypingDelay::milliseconds($text))->milliseconds();
            $client->stopTyping($chatId);
        });
    }

    /** O atendente viu a conversa: o cliente recebe o "visto" sem precisar de uma resposta. */
    public function seen(Ticket $ticket): void
    {
        $this->attempt('visto', function () use ($ticket): void {
            $contact = $ticket->contact()->firstOrFail();

            $this->markSeen(new WahaClient($ticket->channel()->firstOrFail()), $ticket, $contact->chatId());
        });
    }

    /**
     * O atendente grava ou digita: marca a conversa já, na requisição, e o aviso ao WAHA sai depois da resposta (o Livewire
     * enfileira as ações do componente, e a troca de conversa esperava o WAHA voltar). Autorização e limite ficam em quem chama.
     */
    public function announce(Ticket $ticket, bool $on, bool $recording): void
    {
        $channel = $ticket->channel()->firstOrFail();
        $contact = $ticket->contact()->firstOrFail();

        if (! $channel->isConnected()) {
            return;
        }

        $chatId = $contact->chatId();

        // Antes do WAHA: o envio do próprio atendente, logo atrás na fila, já acha a conversa humana; o `offline` pendente perde a vez.
        $on ? $this->humanActive($channel, $chatId) : $this->scheduleOffline($channel);

        // Só o aviso mais novo da conversa vai ao WAHA: um "digitando" atrasado não chega depois do "parou".
        $sequence = $this->panelSequenceKey($ticket->id);
        Cache::add($sequence, 0, now()->addDay());
        $mine = Cache::increment($sequence);

        defer(function () use ($channel, $chatId, $on, $recording, $sequence, $mine): void {
            $latest = Cache::get($sequence); // o Redis devolve o inteiro como texto

            if (is_numeric($latest) && (int) $latest === $mine) {
                $this->sendPanelPresence($channel, $chatId, $on, $recording);
            }
        });
    }

    /** O bloco Esperar já mostrou o "digitando…": a próxima mensagem do bot não o repete. */
    public function botTyped(Ticket $ticket): void
    {
        Cache::put('presence-typed:'.$ticket->id, 1, now()->addSeconds(self::BOT_TYPED_SECONDS));
    }

    /** "Digitando…" (com `online` antes, como na sequência do WAHA) ou "gravando áudio…"; melhor esforço, como o resto da presença. */
    private function sendPanelPresence(Channel $channel, string $chatId, bool $on, bool $recording): void
    {
        // WAHA lento há pouco: o aviso do painel fica de fora, senão cada atendente digitando prende workers do PHP-FPM.
        if (Cache::has($this->panelSlowKey($channel->id))) {
            return;
        }

        $client = new WahaClient($channel, self::PANEL_PRESENCE_TIMEOUT_SECONDS);
        $online = $this->onlineKey($channel->id);
        $goOnline = $on && ! $recording && Cache::add($online, 1, self::ONLINE_WINDOW_SECONDS);

        try {
            if ($goOnline) {
                $client->setPresence('online');
            }

            $client->setPresence($on ? ($recording ? 'recording' : 'typing') : 'paused', $chatId);
        } catch (ConnectionException $e) {
            // Sem resposta a tempo: o WAHA costuma aplicar mesmo assim, então o `online` fica marcado.
            Cache::put($this->panelSlowKey($channel->id), 1, now()->addSeconds(self::PANEL_SLOW_PAUSE_SECONDS));
            Log::warning('Presença do painel sem resposta do WAHA; avisos pausados', ['canal' => $channel->id, 'erro' => $e->getMessage()]);
        } catch (Throwable $e) {
            if ($goOnline) {
                Cache::forget($online); // não deu certo: o próximo aviso tenta de novo
            }

            Log::warning('Presença do painel falhou e foi ignorada', ['erro' => $e->getMessage()]);
        }
    }

    /**
     * Uma chamada `online` por janela, não por mensagem nem por aviso de digitação. O WAHA só marca `online` sozinho se
     * `WAHA_PRESENCE_AUTO_ONLINE` estiver ligado (aqui não está); o `offline` (`goOffline`) fecha a janela.
     */
    private function ensureOnline(WahaClient $client, Channel $channel): void
    {
        $key = $this->onlineKey($channel->id);

        if (! Cache::add($key, 1, self::ONLINE_WINDOW_SECONDS)) {
            return;
        }

        $this->attempt('online', function () use ($client, $key): void {
            try {
                $client->setPresence('online');
            } catch (Throwable $e) {
                Cache::forget($key); // não deu certo: o próximo envio tenta de novo

                throw $e;
            }
        });
    }

    /**
     * O atendente está digitando ou gravando nesta conversa: o bot não mexe na presença dela e o `offline` do canal espera.
     * Agendar de novo troca o token, então o `offline` que um envio do bot deixou pendente perde a vez.
     */
    public function humanActive(Channel $channel, string $chatId): void
    {
        $this->markHuman($channel, $chatId);
        $this->scheduleOffline($channel);
    }

    public function isHumanActive(Channel $channel, ?string $chatId = null): bool
    {
        return Cache::has($this->humanKey($channel->id, $chatId));
    }

    private function markHuman(Channel $channel, string $chatId): void
    {
        $until = now()->addSeconds(self::HUMAN_ACTIVE_SECONDS);

        Cache::put($this->humanKey($channel->id, $chatId), 1, $until);
        Cache::put($this->humanKey($channel->id), 1, $until);
    }

    private function humanKey(int $channelId, ?string $chatId = null): string
    {
        return "presence-human:{$channelId}".($chatId === null ? '' : ":{$chatId}");
    }

    public function scheduleOffline(Channel $channel, ?int $delaySeconds = null): void
    {
        $this->offline->schedule($channel, $delaySeconds);
    }

    /**
     * A mensagem do cliente abriu a janela de presença: a sessão fica online (a janela é a mesma do bot e do atendente), o
     * chat é assinado e o `offline` só sai depois da janela, adiado como sempre pelo "humano ativo".
     */
    public function openClientWindow(WahaClient $client, Channel $channel, string $chatId): void
    {
        $this->ensureOnline($client, $channel);
        $this->attempt('assinar presença', fn () => $client->check(
            $client->http()->post('/api/'.$client->sessionName().'/presence/'.$chatId.'/subscribe'),
        ));
        $this->scheduleOffline($channel, max(OfflineSchedule::OFFLINE_AFTER_SECONDS, config()->integer('presence.window_seconds')));
    }

    public function goOffline(Channel $channel, string $token): void
    {
        if (! $this->offline->isCurrent($channel, $token)) {
            return;
        }

        if ($this->isHumanActive($channel)) {
            $this->scheduleOffline($channel);

            return;
        }

        Cache::forget($this->onlineKey($channel->id));
        $this->attempt('offline', fn () => (new WahaClient($channel))->setPresence('offline'));
    }

    /** Só o que chegou depois do último visto enviado: reenviar os mesmos ids a cada resposta é requisição à toa. */
    private function markSeen(WahaClient $client, Ticket $ticket, string $chatId, ?int $timeoutSeconds = null): void
    {
        $stored = Cache::get($this->seenKey($ticket->id));
        $seenUpTo = is_numeric($stored) ? (int) $stored : 0; // o Redis devolve o inteiro como texto

        $received = LastInboundMark::newerThan($ticket->id, $seenUpTo, self::LAST_SEEN_IDS);

        $ids = [];
        $newest = $seenUpTo;

        foreach ($received as $message) {
            if ($message->wa_message_id !== null) {
                $newest = max($newest, $message->id);
                // O WAHA só aceita o id completo `false_{chat}_{id}` (mensagem do cliente); só o final dá 500.
                $ids[] = 'false_'.$chatId.'_'.$message->wa_message_id;
            }
        }

        if ($ids !== []) {
            $client->sendSeen($chatId, $ids, $timeoutSeconds);
            Cache::put($this->seenKey($ticket->id), $newest, now()->addDay());
        }
    }

    private function attempt(string $step, \Closure $action): void
    {
        try {
            $action();
        } catch (Throwable $e) {
            Log::warning("Presença ({$step}) falhou e foi ignorada", ['erro' => $e->getMessage()]);
        }
    }

    private function onlineKey(int $channelId): string
    {
        return "presence-online:{$channelId}";
    }

    private function panelSequenceKey(int $ticketId): string
    {
        return "presence-panel-seq:{$ticketId}";
    }

    private function panelSlowKey(int $channelId): string
    {
        return "presence-panel-slow:{$channelId}";
    }

    private function seenKey(int $ticketId): string
    {
        return "presence-seen-upto:{$ticketId}";
    }
}
