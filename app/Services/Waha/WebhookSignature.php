<?php

namespace App\Services\Waha;

use App\Settings\WahaSettings;
use Illuminate\Http\Request;

use function hash_equals;
use function hash_hmac;
use function is_bool;
use function strtolower;

/** A assinatura HMAC SHA-512 que o WAHA põe em cada webhook. O controller e o limitador de requisições decidem a partir dela. */
final class WebhookSignature
{
    private const CACHED = 'waha.webhook_signature_valid';

    /**
     * O limitador e o controller recebem a mesma requisição: o resultado fica guardado nela e o HMAC (proporcional ao corpo) roda
     * uma vez só.
     */
    public static function valid(Request $request): bool
    {
        $cached = $request->attributes->get(self::CACHED);

        if (is_bool($cached)) {
            return $cached;
        }

        $valid = self::check($request);
        $request->attributes->set(self::CACHED, $valid);

        return $valid;
    }

    private static function check(Request $request): bool
    {
        $signature = $request->headers->get('X-Webhook-Hmac') ?? '';
        $algorithm = strtolower($request->headers->get('X-Webhook-Hmac-Algorithm') ?? 'sha512');

        if ($signature === '' || $algorithm !== 'sha512') {
            return false;
        }

        return hash_equals(hash_hmac('sha512', $request->getContent(), WahaSettings::webhookSecret()), strtolower($signature));
    }
}
