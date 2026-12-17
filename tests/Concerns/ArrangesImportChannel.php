<?php

namespace Tests\Concerns;

use App\Models\Channel;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

/** Cenário comum dos testes de importação de histórico: WAHA configurado, relógio parado, fila falsa e um canal conectado. */
trait ArrangesImportChannel
{
    private Channel $channel;

    private function arrangeImportChannel(int $backfillDays): void
    {
        config(['services.waha.url' => 'http://waha.test:3000', 'services.waha.key' => 'test-key']);
        $this->travelTo(now()->startOfSecond());
        Queue::fake();
        User::factory()->create();
        $this->channel = Channel::factory()->connected()->create(['waha_session' => 'main', 'backfill_days' => $backfillDays]);
    }
}
