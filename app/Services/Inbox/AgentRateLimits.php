<?php

namespace App\Services\Inbox;

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

/** Os freios por atendente da barra de envio: mensagens enviadas e avisos de presença. */
final class AgentRateLimits
{
    /** "Gravando áudio…" chega a cada poucos segundos; limite próprio, mais folgado que o de envio. */
    private const PRESENCE_PER_MINUTE = 20;

    /** O "parou de digitar" tem teto próprio, separado do "digitando", para não gastar o dele. */
    private const PRESENCE_OFF_PER_MINUTE = 60;

    /** Freio contra conta comprometida ou laço no navegador: reserva `$count` envios, ou nenhum se não cabem. */
    public function reserveSends(User $user, int $count): bool
    {
        $key = "send-message:{$user->id}";
        $max = config()->integer('security.send_message_per_minute');

        if (RateLimiter::remaining($key, $max) < $count) {
            return false;
        }

        if ($count > 0) {
            RateLimiter::increment($key, 60, $count);
        }

        return true;
    }

    /** Só confere (sem gastar) se `$count` envios cabem: para recusar antes de uma ação que não se desfaz. */
    public function canSend(User $user, int $count): bool
    {
        return RateLimiter::remaining("send-message:{$user->id}", config()->integer('security.send_message_per_minute')) >= $count;
    }

    public function allowPresence(User $user): bool
    {
        return RateLimiter::attempt("presence:{$user->id}", self::PRESENCE_PER_MINUTE, fn (): bool => true, 60) === true;
    }

    public function allowPresenceOff(User $user): bool
    {
        return RateLimiter::attempt("presence-off:{$user->id}", self::PRESENCE_OFF_PER_MINUTE, fn (): bool => true, 60) === true;
    }
}
