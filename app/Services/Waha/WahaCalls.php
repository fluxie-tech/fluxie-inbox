<?php

namespace App\Services\Waha;

use App\Models\Channel;
use App\Settings\CallSettings;

use function is_array;

/**
 * Aplica a recusa de ligações em cada sessão pelo app `calls` do WAHA. Gravar (POST/PUT) reinicia a sessão por alguns
 * segundos, então só se grava quando o app existente difere do desejado; e o WAHA cria app até para sessão que não existe,
 * por isso o lote só visita canais ativos e conectados.
 */
class WahaCalls
{
    use AppliesToWorkingChannels;

    /** O aviso no log quando `apply` falha. */
    private const FAILURE_MESSAGE = 'Não foi possível aplicar a recusa de ligações no WAHA.';

    /** @return bool `true` quando escreveu no WAHA, `false` quando já estava como deveria */
    public function apply(Channel $channel): bool
    {
        $client = new WahaClient($channel);
        $session = $client->sessionName();
        $id = 'app_'.$session;

        $response = $client->http()->get('/api/apps', ['session' => $session]);
        $client->check($response);

        $existing = null;

        foreach ((array) $response->json() as $app) {
            if (is_array($app) && ($app['id'] ?? null) === $id) {
                $existing = $app;
            }
        }

        if (! CallSettings::rejects()) {
            if ($existing === null) {
                return false;
            }

            $deleted = $client->http()->delete('/api/apps/'.$id);

            // 404: o app sumiu entre a consulta e a remoção, que é o resultado desejado.
            if ($deleted->status() !== 404) {
                $client->check($deleted);
            }

            return true;
        }

        $config = [
            'dm' => ['reject' => true, 'message' => CallSettings::message()],
            'group' => ['reject' => true],
        ];

        if ($existing === null) {
            $client->check($client->http()->post('/api/apps', ['app' => 'calls', 'id' => $id, 'session' => $session, 'config' => $config]));

            return true;
        }

        if (($existing['enabled'] ?? false) === true && ($existing['config'] ?? null) == $config) {
            return false;
        }

        $client->check($client->http()->put('/api/apps/'.$id, ['app' => 'calls', 'id' => $id, 'session' => $session, 'config' => $config, 'enabled' => true]));

        return true;
    }
}
