<?php

namespace App\Services\Waha;

use App\Models\Channel;

use function array_intersect_key;
use function is_array;
use function is_string;

/**
 * Liga em cada sessão o app `brazilian-phone-numbers` do WAHA: ele normaliza o nono dígito e consulta o número no WhatsApp
 * (strict + lookup), com cache em memória e em disco. Vale sempre, não depende de configuração do usuário. Como em `WahaCalls`,
 * gravar (POST/PUT) reinicia a sessão por alguns segundos: só se grava quando o app existente difere do desejado, e o lote só
 * visita canais ativos e conectados. O id é próprio (`brphone_<sessão>`) para não colidir com o `app_<sessão>` das ligações.
 */
class WahaPhoneNumbers
{
    use AppliesToWorkingChannels;

    /** O aviso no log quando `apply` falha. */
    private const FAILURE_MESSAGE = 'Não foi possível aplicar o app de números brasileiros no WAHA.';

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
}
