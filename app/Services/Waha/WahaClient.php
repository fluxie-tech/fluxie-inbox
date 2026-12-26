<?php

namespace App\Services\Waha;

use App\Models\Channel;
use App\Settings\WahaSettings;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

use function array_filter;
use function is_array;
use function mb_substr;
use function preg_replace;

/**
 * Cliente HTTP do WAHA para uma sessão (canal).
 *
 * Não guarda cache de configuração: base URL e API key vêm do ambiente (WahaSettings).
 */
class WahaClient
{
    public const TIMEOUT_SECONDS = 15;

    public function __construct(private readonly Channel $channel, private readonly int $timeoutSeconds = self::TIMEOUT_SECONDS) {}

    /**
     * @return array<string, mixed>
     */
    public function session(): array
    {
        return $this->decode($this->http()->get('/api/sessions/'.$this->sessionName()));
    }

    public function start(): void
    {
        $existing = $this->http()->get('/api/sessions/'.$this->sessionName());

        if ($existing->status() === 404) {
            $this->check($this->http()->post('/api/sessions', [
                'name' => $this->sessionName(),
                'start' => true,
                'config' => $this->sessionConfig(),
            ]));

            return;
        }

        $this->check($existing);

        // Sessão já existe: reaplica a configuração (webhook/HMAC) e inicia (idempotente).
        $this->check($this->http()->put('/api/sessions/'.$this->sessionName(), [
            'name' => $this->sessionName(),
            'config' => $this->sessionConfig(),
        ]));
        $this->check($this->http()->post($this->sessionPath('/start', true)));
    }

    /**
     * @return array<string, mixed>
     */
    private function sessionConfig(): array
    {
        return ['webhooks' => [[
            'url' => WahaSettings::webhookUrl(),
            'events' => ['session.status', 'message', 'message.any', 'message.waiting', 'message.ack', 'message.reaction', 'message.edited', 'message.revoked', 'presence.update'],
            'hmac' => ['key' => WahaSettings::webhookSecret()],
            'retries' => ['policy' => 'exponential', 'delaySeconds' => 3, 'attempts' => 8],
        ]]];
    }

    public function stop(): void
    {
        $this->acceptMissing($this->http()->post($this->sessionPath('/stop', true)));
    }

    public function restart(): void
    {
        $this->check($this->http()->post($this->sessionPath('/restart', true)));
    }

    public function logout(): void
    {
        // A rota atual é `POST /api/sessions/{sessão}/logout` (conferida no OpenAPI do WAHA 2026.10.1); `/api/{sessão}/logout` não existe.
        $this->acceptMissing($this->http()->post($this->sessionPath('/logout', true)));
    }

    /** Remove a sessão no WAHA (idempotente). O canal e os tickets daqui não são tocados. */
    public function deleteSession(): void
    {
        $this->acceptMissing($this->http()->delete('/api/sessions/'.$this->sessionName()));
    }

    public function requestPairingCode(string $phoneNumber): string
    {
        $response = $this->http()->post($this->sessionPath('/auth/request-code'), [
            'phoneNumber' => preg_replace('/\D/', '', $phoneNumber),
        ]);

        if ($response->status() === 422) {
            throw new WahaRequestException(422, 'Inicie a sessão antes de pedir o código');
        }

        $body = $this->decode($response);

        $code = $body['code'] ?? null;

        if (! \is_string($code) || $code === '') {
            throw new WahaRequestException($response->status(), 'O WAHA não devolveu um código de pareamento');
        }

        return $code;
    }

    /**
     * @return array<string, mixed>
     */
    public function sendText(string $chatId, string $text, ?string $replyTo = null): array
    {
        return $this->decode($this->http()->post('/api/sendText', array_filter([
            'session' => $this->sessionName(),
            'chatId' => $chatId,
            'text' => $text,
            'reply_to' => $replyTo,
        ], fn ($value) => $value !== null)));
    }

    /**
     * @param  list<string>  $messageIds  ids das mensagens do cliente; o GOWS só marca como lida com eles
     */
    public function sendSeen(string $chatId, array $messageIds = [], ?int $timeoutSeconds = null): void
    {
        $request = $timeoutSeconds === null ? $this->http() : $this->http()->timeout($timeoutSeconds);

        $this->check($request->post('/api/sendSeen', array_filter([
            'session' => $this->sessionName(),
            'chatId' => $chatId,
            'messageIds' => $messageIds,
        ])));
    }

    public function startTyping(string $chatId): void
    {
        $this->check($this->http()->post('/api/startTyping', [
            'session' => $this->sessionName(),
            'chatId' => $chatId,
        ]));
    }

    public function stopTyping(string $chatId): void
    {
        $this->check($this->http()->post('/api/stopTyping', [
            'session' => $this->sessionName(),
            'chatId' => $chatId,
        ]));
    }

    /**
     * Presença da sessão (`online`/`offline`) ou, com `$chatId`, a presença naquela conversa (`typing`, `recording`, `paused`).
     */
    public function setPresence(string $presence, ?string $chatId = null): void
    {
        $this->check($this->http()->post($this->sessionPath('/presence'), array_filter([
            'chatId' => $chatId,
            'presence' => $presence,
        ])));
    }

    /**
     * Requisição já autenticada, para as classes que falam com o WAHA em nome deste canal (ex.: `WahaMedia`).
     */
    public function http(): PendingRequest
    {
        return Http::baseUrl(WahaSettings::baseUrl())
            ->withHeaders(['X-Api-Key' => WahaSettings::apiKey()])
            ->acceptJson()
            ->timeout($this->timeoutSeconds);
    }

    public function sessionName(): string
    {
        return $this->channel->waha_session;
    }

    public function check(Response $response): void
    {
        if ($response->failed()) {
            throw new WahaRequestException($response->status(), $this->messageFor($response));
        }
    }

    private function sessionPath(string $suffix, bool $management = false): string
    {
        $prefix = $management ? '/api/sessions/' : '/api/';

        return $prefix.$this->sessionName().$suffix;
    }

    private function acceptMissing(Response $response): void
    {
        if ($response->status() === 404) {
            return;
        }

        $this->check($response);
    }

    private function messageFor(Response $response): string
    {
        $body = mb_substr($response->body(), 0, 200);

        $message = $response->json('message') ?? $response->json('exception.message');

        if (\is_string($message) && $message !== '') {
            $body = $message;
        }

        return "WAHA respondeu {$response->status()}: {$body}";
    }

    /**
     * @return array<string, mixed>
     */
    public function decode(Response $response): array
    {
        $this->check($response);

        $body = $response->json();

        return is_array($body) ? array_filter($body, is_string(...), ARRAY_FILTER_USE_KEY) : [];
    }
}
