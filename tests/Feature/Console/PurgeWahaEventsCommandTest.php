<?php

namespace Tests\Feature\Console;

use App\Models\WahaEvent;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

use function range;

class PurgeWahaEventsCommandTest extends TestCase
{
    use RefreshDatabase;

    private function event(string $id, CarbonInterface $at): WahaEvent
    {
        return WahaEvent::create([
            'waha_event_id' => $id,
            'event' => 'message',
            'session' => 'main',
            'payload' => ['id' => $id],
            'received_at' => $at,
        ]);
    }

    public function test_apaga_so_os_eventos_com_mais_de_7_dias(): void
    {
        $this->event('evt_8d', now()->subDays(8));
        $this->event('evt_30d', now()->subDays(30));
        $this->event('evt_6d', now()->subDays(6));

        $this->artisan('app:purge-waha-events')->expectsOutputToContain('Eventos apagados: 2')->assertSuccessful();

        $this->assertSame(['evt_6d'], WahaEvent::query()->pluck('waha_event_id')->all());
    }

    public function test_evento_no_limite_exato_fica(): void
    {
        $this->freezeTime();
        $this->event('evt_limite', now()->subDays(7));

        $this->artisan('app:purge-waha-events')->expectsOutputToContain('Eventos apagados: 0')->assertSuccessful();

        $this->assertSame(1, WahaEvent::count());
    }

    public function test_apaga_em_varios_lotes(): void
    {
        foreach (range(1, 5) as $i) {
            $this->event("evt_old_{$i}", now()->subDays(10));
        }
        $this->event('evt_novo', now());

        $this->artisan('app:purge-waha-events', ['--batch' => 2])->expectsOutputToContain('Eventos apagados: 5')->assertSuccessful();

        $this->assertSame(['evt_novo'], WahaEvent::query()->pluck('waha_event_id')->all());
    }
}
