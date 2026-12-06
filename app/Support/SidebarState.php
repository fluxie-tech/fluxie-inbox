<?php

namespace App\Support;

use App\Enums\ChannelStatus;
use App\Enums\TicketStatus;
use App\Models\Channel;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Alerts\AlertRecipients;

/** O que o menu lateral mostra além dos links: pendências do usuário e se o WhatsApp está fora do ar. */
class SidebarState
{
    /** @return array{waiting: int, breached: int} */
    public function counts(User $user): array
    {
        $visible = fn () => Ticket::query()->open()->visibleTo($user);

        return [
            'waiting' => $visible()->where('status', TicketStatus::AGUARDANDO->value)->count(),
            'breached' => app(AlertRecipients::class)->breachedFor($user)->count(),
        ];
    }

    /** Há canal cadastrado, nenhum está conectado e a queda já foi confirmada (passou a tolerância de uma oscilação). */
    public function whatsappDown(): bool
    {
        // Canal desativado de propósito não é queda: só os ativos contam.
        $active = fn () => Channel::query()->where('active', true);

        return $active()->exists()
            && ! $active()->where('status', ChannelStatus::WORKING->value)->exists()
            && Channel::query()->confirmedDown()->exists();
    }
}
