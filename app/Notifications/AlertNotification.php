<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Base dos alertas guardados no sino (banco) e entregues na hora (broadcast). O payload leva só ids e `kind`:
 * texto de cliente nunca entra aqui. A tela e o módulo de som decidem o que mostrar a partir do `kind`.
 */
abstract class AlertNotification extends Notification
{
    /**
     * @SuppressWarnings("PHPMD.UnusedFormalParameter")
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'broadcast'];
    }

    /** @return array<string, int|string|array<string, int>> */
    abstract public function toArray(object $notifiable): array;
}
