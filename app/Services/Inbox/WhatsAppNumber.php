<?php

namespace App\Services\Inbox;

use App\Models\Channel;
use App\Services\Waha\WahaClient;
use App\Services\Waha\WahaContacts;
use App\Services\Waha\WahaRequestException;
use Illuminate\Http\Client\ConnectionException;

class WhatsAppNumber
{
    /**
     * Público para a janela conferir um telefone novo antes de cadastrar o contato (número sem WhatsApp não vira contato).
     *
     * @return array{chatId: string, pn: ?string} o que o WhatsApp registra para o número
     *
     * @throws ConversationNotStarted
     */
    public function assertExists(string $waId, Channel $channel): array
    {
        try {
            $found = (new WahaContacts(new WahaClient($channel)))->lookup($waId);
        } catch (WahaRequestException|ConnectionException) {
            throw new ConversationNotStarted('Não foi possível confirmar o número agora. Tente de novo em instantes.');
        }

        if ($found === null) {
            throw new ConversationNotStarted('Este número não tem WhatsApp.');
        }

        return $found;
    }
}
