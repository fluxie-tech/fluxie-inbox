<?php

namespace App\Services\Waha;

use function explode;
use function is_string;
use function preg_replace;
use function rawurlencode;
use function trim;

/** Consultas do WAHA sobre contatos do WhatsApp (separadas do `WahaClient`, que já tem métodos demais). */
class WahaContacts
{
    public function __construct(private readonly WahaClient $client) {}

    /** O número tem conta no WhatsApp? `$waId` como `5516999999999@c.us`; só os dígitos vão ao WAHA. */
    public function numberExists(string $waId): bool
    {
        return $this->lookup($waId) !== null;
    }

    /**
     * A consulta completa: `chatId` é como o WhatsApp endereça o número (pode ser `…@lid`) e `pn` o telefone registrado
     * (`…@c.us`), que pode diferir do digitado (nono dígito) e pode faltar. `null` quando o número não tem conta.
     *
     * @return array{chatId: string, pn: ?string}|null
     */
    public function lookup(string $waId): ?array
    {
        $phone = (string) preg_replace('/\D/', '', explode('@', $waId)[0]);

        $response = $this->client->http()->get('/api/contacts/check-exists', ['phone' => $phone, 'session' => $this->client->sessionName()]);
        $this->client->check($response);

        if ($response->json('numberExists') !== true) {
            return null;
        }

        $chatId = $response->json('chatId');
        $pn = $response->json('pn');
        $pnDigits = is_string($pn) ? (string) preg_replace('/\D/', '', explode('@', $pn)[0]) : '';

        return [
            'chatId' => is_string($chatId) && $chatId !== '' ? $chatId : $phone.'@c.us',
            'pn' => $pnDigits === '' ? null : $pnDigits.'@c.us',
        ];
    }

    /** O telefone (`5516999999999@c.us`) por trás de um `@lid`; `null` quando o WAHA não o conhece. */
    public function phoneForLid(string $lid): ?string
    {
        $response = $this->client->http()->get('/api/'.$this->client->sessionName().'/lids/'.rawurlencode($lid));

        if ($response->status() === 404) {
            return null;
        }

        $this->client->check($response);
        $phone = $response->json('pn');

        return is_string($phone) && $phone !== '' ? $phone : null;
    }

    /**
     * A URL da foto de perfil (CDN do WhatsApp, pública e que vence). `null` quando o contato não tem foto ou a escondeu: o
     * WAHA responde 404 ou devolve o campo vazio. Sem `refresh`: o WAHA guarda a URL por 24 h e avisa de `rate-overlimit`.
     */
    public function profilePictureUrl(string $id): ?string
    {
        $response = $this->client->http()->get('/api/contacts/profile-picture', ['contactId' => $id, 'session' => $this->client->sessionName()]);

        if ($response->status() === 404) {
            return null;
        }

        $this->client->check($response);
        $url = $response->json('profilePictureURL');

        return is_string($url) && trim($url) !== '' ? trim($url) : null;
    }

    /**
     * Os nomes que o WhatsApp tem para o contato: `agenda` (salvo no celular da empresa) e `push` (o que o cliente escolheu).
     * `$id` é `…@c.us` ou `…@lid`. Contato desconhecido (404) ou campo vazio vira `null`.
     *
     * @return array{agenda: ?string, push: ?string}
     */
    public function contactNames(string $id): array
    {
        $response = $this->client->http()->get('/api/contacts', ['contactId' => $id, 'session' => $this->client->sessionName()]);

        if ($response->status() === 404) {
            return ['agenda' => null, 'push' => null];
        }

        $this->client->check($response);
        $clean = fn (mixed $name): ?string => is_string($name) && trim($name) !== '' ? trim($name) : null;

        return ['agenda' => $clean($response->json('name')), 'push' => $clean($response->json('pushname'))];
    }
}
