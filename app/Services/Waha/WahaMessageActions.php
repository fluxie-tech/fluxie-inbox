<?php

namespace App\Services\Waha;

use App\Models\Message;
use App\Services\Inbox\MessageActionFailed;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;

use function explode;
use function rawurlencode;

/**
 * Reagir, editar e apagar uma mensagem no WhatsApp. O id é o completo (`{fromMe}_{chat}_{id}`); o chat e o id vão
 * codificados na rota. Qualquer recusa vira `MessageActionFailed` com o motivo para a tela.
 */
class WahaMessageActions
{
    /** Roda dentro da ação da Inbox, a mesma fila do Livewire da troca de conversa: um WAHA lento não pode segurá-la por 15 s. */
    private const TIMEOUT_SECONDS = 5;

    public function __construct(private readonly WahaClient $client) {}

    /** O cliente do canal da mensagem. */
    public static function for(Message $message): self
    {
        return new self(new WahaClient($message->channel()->firstOrFail(), self::TIMEOUT_SECONDS));
    }

    /** Emoji vazio remove a reação. */
    public function react(string $fullId, string $emoji): void
    {
        $this->run(fn (): Response => $this->client->http()->put('/api/reaction', [
            'session' => $this->client->sessionName(),
            'messageId' => $fullId,
            'reaction' => $emoji,
        ]));
    }

    public function edit(string $fullId, string $text): void
    {
        $this->run(fn (): Response => $this->client->http()->put($this->path($fullId), ['text' => $text]));
    }

    public function revoke(string $fullId): void
    {
        $this->run(fn (): Response => $this->client->http()->delete($this->path($fullId)));
    }

    /** O chat da rota é a parte do meio do id completo (nem o número nem o `lid` têm `_`). */
    private function path(string $fullId): string
    {
        return '/api/'.$this->client->sessionName().'/chats/'.rawurlencode(explode('_', $fullId)[1]).'/messages/'.rawurlencode($fullId);
    }

    /** @param  Closure(): Response  $request */
    private function run(Closure $request): void
    {
        try {
            $this->client->check($request());
        } catch (WahaRequestException $e) {
            throw MessageActionFailed::fromWaha($e);
        } catch (ConnectionException) {
            throw MessageActionFailed::unreachable();
        }
    }
}
