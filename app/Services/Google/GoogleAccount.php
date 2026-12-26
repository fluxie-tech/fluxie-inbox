<?php

namespace App\Services\Google;

use App\Enums\GoogleConnectionStatus;
use App\Models\Contact;
use App\Models\GoogleConnection;
use App\Settings\GoogleSettings;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

use function in_array;
use function is_int;
use function is_string;

/** A conta Google conectada: guarda os tokens e entrega um token de acesso válido, renovando quando preciso. */
class GoogleAccount
{
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const REVOKE_URL = 'https://oauth2.googleapis.com/revoke';

    /** Só se renova depois de um 401 com este tempo de sobra no prazo do envio. */
    private const RENEW_SECONDS = 15;

    /** Tempo limite das chamadas HTTP ao Google (token e revogação). */
    private const HTTP_TIMEOUT_SECONDS = 15;

    /** Renova com folga: um token que vence no meio de uma chamada falharia. */
    private const REFRESH_MARGIN_SECONDS = 60;

    public function current(): ?GoogleConnection
    {
        return GoogleConnection::query()->first();
    }

    public function isConnected(): bool
    {
        return $this->current()?->status === GoogleConnectionStatus::CONNECTED;
    }

    /** Grava a conta (a única linha). Sem refresh token novo, o antigo é mantido. */
    public function connect(string $email, string $accessToken, ?string $refreshToken, int $expiresIn): GoogleConnection
    {
        return DB::transaction(function () use ($email, $accessToken, $refreshToken, $expiresIn): GoogleConnection {
            // Outra conta: o espelho de contatos era da anterior, então recomeça (uma só UPDATE). A mesma conta não zera nada.
            // Conexão de antes do registro do último e-mail: a conta salva é a anterior.
            $last = GoogleSettings::lastAccountEmail() ?? $this->current()?->account_email;

            if ($last !== null && $last !== $email) {
                Contact::query()->toBase()->update([
                    'google_resource_name' => null, 'google_etag' => null, 'google_payload_hash' => null,
                    'google_synced_at' => null, 'google_error' => null, 'google_auto_at' => null, 'google_link_only' => false, 'google_pulled_at' => null,
                ]);
            }

            GoogleSettings::rememberAccount($email);

            $connection = $this->current() ?? new GoogleConnection;

            $connection->fill([
                'account_email' => $email,
                'access_token' => $accessToken,
                'refresh_token' => $refreshToken ?? $connection->refresh_token,
                'expires_at' => now()->addSeconds($expiresIn),
                'status' => GoogleConnectionStatus::CONNECTED,
                'last_error' => null,
                'connected_at' => now(),
            ])->save();

            return $connection;
        });
    }

    /** Revoga o acesso no Google (falha tolerada, sem o token no log) e apaga a conta. */
    public function disconnect(): void
    {
        $token = $this->current()?->refresh_token;

        if ($token !== null) {
            try {
                $response = Http::asForm()->timeout(self::HTTP_TIMEOUT_SECONDS)->post(self::REVOKE_URL, ['token' => $token]);

                if ($response->failed()) {
                    Log::warning('Google: revogação do acesso recusada.', ['status' => $response->status()]);
                }
            } catch (Throwable $e) {
                Log::warning('Google: revogação do acesso falhou.', ['exception' => $e::class]);
            }
        }

        GoogleConnection::query()->delete();
    }

    /** Token de acesso válido, ou `null` se não há conexão utilizável (a razão fica em `last_error`). */
    public function accessToken(): ?string
    {
        $connection = $this->current();

        if ($connection === null || $connection->status !== GoogleConnectionStatus::CONNECTED) {
            return null;
        }

        if ($connection->expires_at !== null && $connection->expires_at->gt(now()->addSeconds(self::REFRESH_MARGIN_SECONDS))) {
            return $connection->access_token;
        }

        return $this->refresh($connection);
    }

    /** Renova o token já, sem olhar a validade: usado quando o Google recusa (401) um token que parecia válido. */
    private function renew(): ?string
    {
        $connection = $this->current();

        return $connection?->status === GoogleConnectionStatus::CONNECTED ? $this->refresh($connection) : null;
    }

    /**
     * 401 com um token que parecia válido (revogado, relógio, rotação): renova uma vez e repete `$call` com o token novo.
     * Sem tempo ou sem token novo (falha passageira do refresh) não é revogação: vira `unavailable`.
     *
     * @template T
     *
     * @param  Closure(string): T  $call
     * @return T
     */
    public function withRenewal(string $token, CarbonInterface $deadline, Closure $call): mixed
    {
        try {
            return $call($token);
        } catch (GooglePeopleException $e) {
            if ($e->reason !== 'unauthorized') {
                throw $e;
            }

            if (now()->addSeconds(self::RENEW_SECONDS)->greaterThan($deadline)) {
                throw new GooglePeopleException('unavailable');
            }

            return $call($this->renew() ?? throw new GooglePeopleException('unavailable'));
        }
    }

    /** O acesso foi recusado pelo Google: só uma nova autorização resolve. */
    public function markNeedsReauth(string $reason): void
    {
        $this->current()?->forceFill(['status' => GoogleConnectionStatus::NEEDS_REAUTH, 'last_error' => $reason])->save();
    }

    /** Só uma nova autorização resolve token recusado ou escopo faltando; os demais erros passam sozinhos ou são só de um contato. */
    public function reauthIfRefused(string $reason): void
    {
        if (in_array($reason, ['unauthorized', 'insufficient_scope'], true)) {
            $this->markNeedsReauth($reason);
        }
    }

    private function refresh(GoogleConnection $connection): ?string
    {
        if ($connection->refresh_token === null) {
            $this->markNeedsReauth('no_refresh_token');

            return null;
        }

        try {
            $response = Http::asForm()->timeout(self::HTTP_TIMEOUT_SECONDS)->post(self::TOKEN_URL, [
                'grant_type' => 'refresh_token',
                'refresh_token' => $connection->refresh_token,
                'client_id' => config('services.google.client_id'),
                'client_secret' => config('services.google.client_secret'),
            ]);
        } catch (Throwable) {
            return $this->refreshFailed($connection);
        }

        if ($response->failed()) {
            return $response->json('error') === 'invalid_grant' || $response->status() === 401
                ? $this->revoked()
                : $this->refreshFailed($connection);
        }

        $token = $response->json('access_token');

        if (! is_string($token) || $token === '') {
            return $this->refreshFailed($connection);
        }

        $expiresIn = $response->json('expires_in');

        $connection->forceFill([
            'access_token' => $token,
            'expires_at' => now()->addSeconds(is_int($expiresIn) ? $expiresIn : 3600),
            'last_error' => null,
        ])->save();

        return $token;
    }

    private function revoked(): null
    {
        $this->markNeedsReauth('invalid_grant');

        return null;
    }

    /** Erro passageiro (rede, 5xx): a conexão continua válida e o próximo job tenta de novo. */
    private function refreshFailed(GoogleConnection $connection): null
    {
        $connection->forceFill(['last_error' => 'token_refresh_failed'])->save();

        return null;
    }
}
