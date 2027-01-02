<?php

namespace App\Enums;

/** O tipo do canal. Só WhatsApp existe. */
enum ChannelKind: string
{
    case WHATSAPP = 'whatsapp';
}
