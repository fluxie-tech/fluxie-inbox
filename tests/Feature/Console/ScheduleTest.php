<?php

namespace Tests\Feature\Console;

use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

use function str_contains;

class ScheduleTest extends TestCase
{
    public function test_nenhuma_tarefa_agendada_segura_o_bloqueio_por_mais_de_60_minutos(): void
    {
        $events = collect(app(Schedule::class)->events())->filter(fn ($event): bool => $event->withoutOverlapping);

        $this->assertGreaterThanOrEqual(4, $events->count());

        foreach ($events as $event) {
            $this->assertLessThanOrEqual(60, $event->expiresAt, (string) $event->command.': o padrão de 24 h prende a tarefa depois de um deploy que mata o processo');
        }
    }

    private function event(string $command): object
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event): bool => str_contains((string) $event->command, $command));
        $this->assertNotNull($event, $command.' não está agendado');

        return $event;
    }

    public function test_comando_agendado_a_cada_cinco_minutos(): void
    {
        $event = $this->event('app:refresh-channel-status');

        $this->assertSame('*/5 * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertSame(10, $event->expiresAt);
        $this->assertTrue($event->runInBackground);
    }

    public function test_backup_diario_as_0215_sem_sobreposicao(): void
    {
        $event = $this->event('app:backup-database');

        $this->assertSame('15 2 * * *', $event->expression);
        $this->assertSame('America/Sao_Paulo', (string) $event->timezone);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertSame(60, $event->expiresAt);
    }

    public function test_checagem_de_backup_de_hora_em_hora(): void
    {
        $event = $this->event('app:check-backup-health');

        $this->assertSame('0 * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }

    public function test_limpeza_de_eventos_do_waha_diaria(): void
    {
        $event = $this->event('app:purge-waha-events');

        $this->assertSame('50 3 * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }

    public function test_limpeza_da_auditoria_do_sistema_diaria(): void
    {
        $event = $this->event('app:purge-audit-logs');

        $this->assertSame('55 3 * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }

    public function test_limpeza_de_bancos_guardados_diaria(): void
    {
        $event = $this->event('app:purge-old-databases');

        $this->assertSame('0 3 * * *', $event->expression);
        $this->assertSame('America/Sao_Paulo', (string) $event->timezone);
        $this->assertTrue($event->withoutOverlapping);
    }
}
