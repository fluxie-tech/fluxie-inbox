<?php

namespace App\Services\Inbox;

use App\Enums\MessageOrigin;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Services\Waha\WahaClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Throwable;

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

    /** Um WAHA lento não pode segurar a fila por causa de um visto. */
    private const BOT_SEEN_TIMEOUT_SECONDS = 3;

    public function __construct(private readonly OfflineSchedule $offline) {}

    /** `$typing` falso (áudio): o cliente já viu "gravando…", então "digitando…" antes da voz seria incoerente. */
    public function before(WahaClient $client, Ticket $ticket, Contact $contact, string $text, bool $typing = true, MessageOrigin $origin = MessageOrigin::PAINEL): void
    {
        $chatId = $contact->wa_id ?? (string) $contact->lid;
        $bot = $origin === MessageOrigin::BOT;
        $channel = $ticket->channel()->firstOrFail();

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

            $this->markSeen(new WahaClient($ticket->channel()->firstOrFail()), $ticket, $contact->wa_id ?? (string) $contact->lid);
        });
    }

    /** O atendente grava ou digita: o cliente vê o aviso. Autorização e limite de chamadas ficam em quem chama. */
    public function announce(Ticket $ticket, bool $on, bool $recording): void
    {
        $channel = $ticket->channel()->firstOrFail();
        $contact = $ticket->contact()->firstOrFail();

        if (! $channel->isConnected()) {
            return;
        }

        $chatId = $contact->wa_id ?? (string) $contact->lid;
        $client = new WahaClient($channel);
        $recording ? $this->recording($client, $chatId, $on) : $this->typing($client, $channel, $chatId, $on);

        // Gravando ou digitando: a conversa fica marcada e o `offline` pendente (de um envio do bot, por exemplo) perde a vez.
        $on ? $this->humanActive($channel, $chatId) : $this->scheduleOffline($channel);
    }

    /** "Gravando áudio…" para o cliente enquanto o atendente grava; melhor esforço, como o resto da presença. */
    public function recording(WahaClient $client, string $chatId, bool $on): void
    {
        $this->attempt($on ? 'gravando' : 'parou de gravar', fn () => $client->setPresence($on ? 'recording' : 'paused', $chatId));
    }

    /** O bloco Esperar já mostrou o "digitando…": a próxima mensagem do bot não o repete. */
    public function botTyped(Ticket $ticket): void
    {
        Cache::put('presence-typed:'.$ticket->id, 1, now()->addSeconds(self::BOT_TYPED_SECONDS));
    }

    /** "Digitando…" para o cliente enquanto o atendente escreve no campo; `online` antes, como na sequência do WAHA. */
    public function typing(WahaClient $client, Channel $channel, string $chatId, bool $on): void
    {
        if ($on) {
            $this->ensureOnline($client, $channel);
        }

        $this->attempt($on ? 'digitando (campo)' : 'parou de digitar (campo)', fn () => $client->setPresence($on ? 'typing' : 'paused', $chatId));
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

        // A ingestão grava o id da última mensagem do cliente: sem nada acima do visto, o banco nem é consultado. Marca ausente consulta.
        $lastIn = Cache::get(self::lastInKey($ticket->id));

        if (is_numeric($lastIn) && (int) $lastIn <= $seenUpTo) {
            return;
        }

        $received = Message::query()
            ->where('ticket_id', $ticket->id)
            ->where('direction', 'in')
            ->whereNotNull('wa_message_id')
            ->where('id', '>', $seenUpTo)
            ->latest('sent_at')
            ->limit(self::LAST_SEEN_IDS)
            ->get();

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

    /** A ingestão chama ao gravar mensagem do cliente com id do WhatsApp: é a marca que o `markSeen` compara com o visto. */
    public static function noteInbound(int $ticketId, int $messageId): void
    {
        Cache::put(self::lastInKey($ticketId), $messageId, now()->addDay());
    }

    private static function lastInKey(int $ticketId): string
    {
        return "presence-last-in:{$ticketId}";
    }

    private function seenKey(int $ticketId): string
    {
        return "presence-seen-upto:{$ticketId}";
    }
}
