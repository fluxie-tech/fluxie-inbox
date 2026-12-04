<?php

namespace App\Services\Inbox;

use App\Models\Message;
use App\Models\TicketNote;

/** Uma linha da conversa: separador de dia (`day`), mensagem (`message`) ou nota interna (`note`). */
final readonly class TimelineRow
{
    public function __construct(
        public string $kind,
        public Message|TicketNote|null $item = null,
        public ?string $dayLabel = null,
        public bool $continues = false,
        public ?string $author = null,
        public ?MessageView $view = null,
    ) {}
}
