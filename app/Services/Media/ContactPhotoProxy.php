<?php

namespace App\Services\Media;

use App\Models\Channel;
use App\Models\Contact;
use App\Models\Ticket;
use App\Services\Inbox\SyncContactPhoto;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

use function explode;
use function in_array;
use function is_int;
use function parse_url;
use function str_ends_with;
use function strlen;
use function strtolower;
use function trim;

/**
 * Mostra a foto do contato sem guardá-la: busca a URL do CDN do WhatsApp (guardada em `contacts.avatar_url`) e repassa os bytes
 * da memória ao navegador. O navegador nunca fala com o CDN e nada vai para disco. URL vencida some da tela (monograma) e pede
 * nova busca da URL ao WAHA, no ritmo de `SyncContactPhoto::queueFor` (no máximo uma por hora por contato).
 */
class ContactPhotoProxy
{
    private const MAX_BYTES = 2_097_152;

    /** Lê um byte a mais que o teto, para saber se o corpo passou dele. */
    private const READ_LIMIT = self::MAX_BYTES + 1;

    /** Ajuste fino: segundos de espera da resposta e da conexão com o CDN. */
    private const TIMEOUT = 5;

    private const CONNECT_TIMEOUT = 3;

    /** `stream` deixa recusar pelo cabeçalho sem ler o corpo. */
    private const OPTIONS = ['stream' => true];

    private const TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    public function response(Contact $contact): Response
    {
        $url = $contact->avatar_url;

        abort_unless($url !== null && self::fromWhatsAppCdn($url), 404);

        try {
            // Tempo curto: cada foto da tela prende um worker enquanto espera; `stream` deixa recusar pelo cabeçalho sem ler o corpo.
            $upstream = Http::timeout(self::TIMEOUT)->connectTimeout(self::CONNECT_TIMEOUT)->withoutRedirecting()->withOptions(self::OPTIONS)->get($url);
        } catch (Throwable) {
            abort(404);
        }

        if (in_array($upstream->status(), [403, 404, 410], true)) {
            $this->expire($contact);
        }

        $type = strtolower(trim(explode(';', $upstream->header('Content-Type'))[0]));

        abort_unless($upstream->successful() && in_array($type, self::TYPES, true) && (int) $upstream->header('Content-Length') <= self::MAX_BYTES, 404);

        // Lê no máximo o teto + 1 byte: um servidor sem Content-Length não faz o corpo inteiro passar pela memória.
        $body = Utils::copyToString($upstream->toPsrResponse()->getBody(), self::READ_LIMIT);

        abort_if(strlen($body) > self::MAX_BYTES, 404);

        return response($body, 200, [
            'Content-Type' => $type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    /** Só o CDN do WhatsApp: a URL vem do WAHA e é buscada pelo servidor, então outro host abriria a rede interna (SSRF). */
    private static function fromWhatsAppCdn(string $url): bool
    {
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');

        return ($parts['scheme'] ?? '') === 'https' && ! isset($parts['user']) && ! isset($parts['port']) && str_ends_with($host, '.whatsapp.net');
    }

    /** O CDN recusou a URL (vencida): tira-a da tela de uma vez e pede outra ao WAHA, com a trava de 1 h do `queueFor`. */
    private function expire(Contact $contact): void
    {
        $contact->forceFill(['avatar_url' => null, 'avatar_checked_at' => null])->save();

        $channelId = Ticket::query()->where('contact_id', $contact->id)->latest('id')->value('channel_id');
        $channel = is_int($channelId) ? Channel::query()->find($channelId) : null;

        if ($channel !== null) {
            app(SyncContactPhoto::class)->queueFor($contact, $channel);
        }
    }
}
