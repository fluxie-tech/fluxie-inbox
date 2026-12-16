<?php

namespace App\Services\Waha;

use App\Enums\ChannelStatus;
use App\Models\Channel;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Liga em cada sessão o app `brazilian-phone-numbers` do WAHA: ele normaliza o nono dígito e consulta o número no WhatsApp
 * (strict + lookup), com cache em memória e em disco. Vale sempre, não depende de configuração do usuário. Como em `WahaCalls`,
 * gravar (POST/PUT) reinicia a sessão por alguns segundos: só se grava quando o app existente difere do desejado, e o lote só
 * visita canais ativos e conectados. O id é próprio (`brphone_<sessão>`) para não colidir com o `app_<sessão>` das ligações.
 */
class WahaPhoneNumbers
{
    private const CONFIG = [
        'strict' => true,
        'lookup' => true,
        'cache' => ['memoryTtl' => '24h', 'persistent' => true, 'persistentTtl' => '31d'],
    ];

    /** @return bool `true` quando escreveu no WAHA, `false` quando já estava como deveria */
    public function apply(Channel $channel): bool
    {
        $client = new WahaClient($channel);
        $session = $client->sessionName();

        $response = $client->http()->get('/api/apps', ['session' => $session]);
        $client->check($response);

        // O WAHA aceita um só app deste tipo por sessão: acha pelo tipo, qualquer que seja o id.
        $existing = null;

        foreach ((array) $response->json() as $app) {
            if (is_array($app) && ($app['app'] ?? null) === 'brazilian-phone-numbers') {
                $existing = $app;
            }
        }

        $id = is_string($existing['id'] ?? null) ? $existing['id'] : 'brphone_'.$session;

        $body = ['app' => 'brazilian-phone-numbers', 'id' => $id, 'session' => $session, 'config' => self::CONFIG, 'enabled' => true];

        if ($existing === null) {
            $client->check($client->http()->post('/api/apps', $body));

            return true;
        }

        // Igual = nossas chaves iguais (chaves extras do WAHA não contam) e não desligado: gravar reinicia a sessão.
        if (($existing['enabled'] ?? true) !== false && array_intersect_key((array) ($existing['config'] ?? []), self::CONFIG) == self::CONFIG) {
            return false;
        }

        $client->check($client->http()->put('/api/apps/'.$id, $body));

        return true;
    }

    public function applyQuietly(Channel $channel): void
    {
        try {
            $this->apply($channel);
        } catch (Throwable $e) {
            Log::warning('Não foi possível aplicar o app de números brasileiros no WAHA.', ['channel' => $channel->id, 'error' => $e->getMessage()]);
        }
    }

    /** @return array{applied: int, unchanged: int, failed: int} */
    public function applyAll(): array
    {
        $result = ['applied' => 0, 'unchanged' => 0, 'failed' => 0];

        $channels = Channel::query()->where('active', true)->where('status', ChannelStatus::WORKING)->get();

        foreach ($channels as $channel) {
            try {
                $result[$this->apply($channel) ? 'applied' : 'unchanged']++;
            } catch (Throwable $e) {
                $result['failed']++;
                Log::warning('Não foi possível aplicar o app de números brasileiros no WAHA.', ['channel' => $channel->id, 'error' => $e->getMessage()]);
            }
        }

        return $result;
    }
}
