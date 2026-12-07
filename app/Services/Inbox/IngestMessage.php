<?php

namespace App\Services\Inbox;

use App\Jobs\SyncContactToGoogleJob;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Message;
use App\Models\WahaEvent;
use App\Services\Google\ContactToPerson;
use App\Settings\GoogleSettings;
use Carbon\CarbonInterface;

/**
 * Transforma um evento `message`/`message.any` do WAHA em contato + ticket + mensagem.
 *
 * Idempotente: o mesmo `wa_message_id` no mesmo canal nunca gera segunda linha.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") a ingestão é o ponto onde contato, ticket, mensagem e as filas se encontram
 */
class IngestMessage
{
    /** Até quanto atraso uma mensagem ao vivo ainda conta como cliente esperando (queda do número, reentrega do WhatsApp). */
    private const LATE_LIVE_SECONDS = 1800;

    public function __construct(
        private readonly ResolveContact $resolveContact,
        private readonly PanelEcho $echo,
        private readonly InboundTicket $tickets,
        private readonly StoreInbound $store,
    ) {}

    public function __invoke(WahaEvent $event): ?Message
    {
        if (CallReplyEcho::matches($event)) {
            return null;
        }

        $channel = $event->channel;
        $incoming = $channel === null ? null : IncomingMessage::fromEvent($event);

        if ($channel === null || $incoming === null) {
            return null;
        }

        $existing = $this->find($channel, $incoming->waId);

        if ($existing !== null) {
            return $existing;
        }

        $contact = ($this->resolveContact)($incoming->peer, $incoming->alternateJid, $incoming->pushName);
        $mode = IngestMode::of($event);
        $this->markForGoogle($contact, $mode);
        $this->queueEnrichment($contact, $channel, $mode);

        // Já há ticket aberto do contato que começou antes desta mensagem: ela pertence a ele, não ao histórico.
        if ($mode === IngestMode::IMPORTED && $this->tickets->hasOpenBefore($channel, $contact, $incoming)) {
            $mode = IngestMode::RECOVERED;
        }

        $adopted = $this->adoptPanelEcho($channel, $contact, $incoming);

        if ($adopted !== null) {
            return $adopted;
        }

        $freshAt = $this->freshAt($event, $incoming, $mode);

        return ($this->store)($channel, $contact, $incoming, $mode, $freshAt, $event->received_at);
    }

    /** O eco de uma mensagem enviada pelo painel não é mensagem nova: a pendente é adotada. */
    private function adoptPanelEcho(Channel $channel, Contact $contact, IncomingMessage $incoming): ?Message
    {
        $pending = $incoming->fromMe && in_array($incoming->type, ['text', 'media'], true) ? $this->echo->match($channel, $contact, $incoming) : null;

        return $pending === null ? null : $this->echo->adopt($pending, $incoming);
    }

    /**
     * Cliente novo ao vivo com celular entra no Google sozinho (a chave do cadastro automático ligada); a marca fica mesmo sem conta, para a varredura.
     * Sem nome na chegada ele só é procurado no Google (`google_link_only`), nunca cadastrado.
     */
    private function markForGoogle(Contact $contact, IngestMode $mode): void
    {
        $newLiveClient = $mode === IngestMode::LIVE && $contact->wasRecentlyCreated;

        if (! $newLiveClient || ! str_ends_with((string) $contact->wa_id, '@c.us') || ! GoogleSettings::autoCreate()) {
            return;
        }

        $named = isset(app(ContactToPerson::class)->map($contact)['names']); // o mesmo nome limpo que vai ao Google
        $contact->forceFill(['google_auto_at' => now(), 'google_link_only' => ! $named])->save();
        SyncContactToGoogleJob::dispatchWhenConnected($contact);
    }

    /**
     * A hora que o bot e a resposta automática chamam de "recente". Ao vivo e com até 30 min de atraso, é a hora em que a
     * mensagem chegou: o cliente que escreveu com o número offline e foi reentregue na volta está esperando agora. Mais velha
     * que isso, ou recuperada e importada, vale a hora de envio (é histórico reprocessado, não cliente esperando).
     */
    private function freshAt(WahaEvent $event, IncomingMessage $incoming, IngestMode $mode): CarbonInterface
    {
        $late = $event->received_at->diffInSeconds($incoming->sentAt, true) <= self::LATE_LIVE_SECONDS;

        return $mode === IngestMode::LIVE && $late ? $event->received_at : $incoming->sentAt;
    }

    /** Nome e foto do contato vêm do WAHA em jobs na fila; a foto só ao vivo, para importar milhares de conversas não virar milhares de chamadas de uma vez. */
    private function queueEnrichment(Contact $contact, Channel $channel, IngestMode $mode): void
    {
        app(FillContactName::class)->queueFor($contact, $channel);

        if ($mode === IngestMode::LIVE) {
            app(SyncContactPhoto::class)->queueFor($contact, $channel);
        }
    }

    private function find(Channel $channel, string $waId): ?Message
    {
        return Message::query()->where('channel_id', $channel->id)->where('wa_message_id', $waId)->first();
    }
}
