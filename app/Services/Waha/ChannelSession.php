<?php

namespace App\Services\Waha;

use App\Models\Channel;
use Throwable;

use function is_string;

/**
 * A sessão do canal no WAHA, para a tela de Canais: apagar e mandar o texto de teste.
 * As exceções do WAHA sobem; quem chama decide como mostrá-las.
 */
final class ChannelSession
{
    private readonly WahaClient $client;

    public function __construct(private readonly Channel $channel)
    {
        $this->client = new WahaClient($channel);
    }

    public function deleteSession(): void
    {
        $this->client->deleteSession();
    }

    /** Devolve o id da mensagem enviada (ou `null` se o WAHA não trouxe). */
    public function sendTestMessage(string $phone, string $text): ?string
    {
        $response = $this->client->sendText($this->channel->normalizeChatId($phone), $text);

        try {
            $this->client->setPresence('offline');
        } catch (Throwable) {
            // Presença online segura o push no celular do atendente; é best-effort, a mensagem já foi enviada.
        }

        $id = $response['id'] ?? null;

        return is_string($id) ? $id : null;
    }
}
