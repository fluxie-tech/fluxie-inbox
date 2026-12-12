<?php

namespace App\Providers;

use Illuminate\Foundation\DevCommands;
use Illuminate\Support\ServiceProvider;

class DevCommandsServiceProvider extends ServiceProvider
{
    /** O `php artisan dev` sobe `queue:listen` sem `--queue`, e a fila `realtime` não rodaria: usa a mesma lista do README. */
    public function boot(): void
    {
        if (! app()->isLocal()) {
            return;
        }

        // Mesmo nome do padrão: o registro do app (prioridade maior) o substitui.
        DevCommands::artisan('queue:listen --tries=1 --timeout=0 --queue=outbound,inbound,realtime,default,google,history,media,bot', 'queue');
    }
}
