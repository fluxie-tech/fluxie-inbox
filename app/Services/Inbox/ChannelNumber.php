<?php

declare(strict_types=1);

namespace App\Services\Inbox;

use App\Models\Channel;

/** Quando a tela mostra por qual número do WhatsApp a conversa entrou. */
final class ChannelNumber
{
    /** Com 2 ou mais canais ativos, o cabeçalho e os cartões mostram o número do canal (Inbox e Histórico). */
    public static function isShown(): bool
    {
        // Uma vez por requisição: a Fila e a conversa perguntam na mesma. O valor vale só durante a requisição; um canal alterado
        // nela deixaria o valor velho, por isso os testes que simulam outra requisição chamam `Once::flush()`.
        return once(fn (): bool => Channel::query()->where('active', true)->count() >= 2);
    }
}
