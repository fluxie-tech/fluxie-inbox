<?php

namespace App\Services\Inbox;

use App\Models\Message;
use App\Models\TicketEvent;
use App\Models\TicketNote;

/** Uma linha da conversa: separador de dia (`day`), mensagem (`message`), nota interna (`note`) ou evento de sistema (`event`, com a frase em `sentence` e a hora em `time`). A mensagem leva em `stamps` os horários de "Dados da mensagem". Tudo no fuso de exibição. */
final readonly class TimelineRow
{
    public function __construct(
        public string $kind,
        public Message|TicketNote|TicketEvent|null $item = null,
        public ?string $dayLabel = null,
        public bool $continues = false,
        public ?string $author = null,
        public ?MessageView $view = null,
        public ?string $sentence = null,
        public ?string $time = null,
        /** @var array{sent: string, delivered: ?string, read: ?string}|null */
        public ?array $stamps = null,
    ) {}
}
