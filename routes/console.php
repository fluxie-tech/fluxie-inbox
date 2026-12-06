<?php

use App\Settings\UpdateSettings;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// `withoutOverlapping()` sem argumento segura o bloqueio por 24 h se o processo morrer no meio (um deploy mata o container):
// a tarefa pararia o dia inteiro. Com 10 minutos o bloqueio de uma rodada morta expira sozinho.
Schedule::command('app:close-inactive-tickets')->everyMinute()->withoutOverlapping(10);
Schedule::command('app:expire-bot-sessions')->everyMinute()->withoutOverlapping(10);
Schedule::command('app:drain-outbox')->everyMinute()->withoutOverlapping(10);
Schedule::command('app:refresh-channel-status')->everyFiveMinutes()->withoutOverlapping(10)->runInBackground();
Schedule::command('app:sync-google-contacts')->everyTenMinutes()->withoutOverlapping(10);
// O backup roda às 02:15 do horário de exibição (o `schedule` das demais tarefas é UTC); a checagem avisa os admins se passar de 26 h sem backup bom (ver config/backup.php).
Schedule::command('app:backup-database')->dailyAt(config()->string('backup.hour'))->timezone(config()->string('app.display_timezone'))->withoutOverlapping(60);
Schedule::command('app:check-backup-health')->hourly()->withoutOverlapping(10);
// Os bancos guardados por uma restauração (para desfazer) ficam 7 dias.
Schedule::command('app:purge-old-databases')->dailyAt('03:00')->timezone(config()->string('app.display_timezone'))->withoutOverlapping(10);
Schedule::command('app:purge-media')->dailyAt('03:30')->withoutOverlapping(10);
Schedule::command('app:purge-notifications')->dailyAt('03:45')->withoutOverlapping(10);
// O envelope bruto de cada webhook (texto e telefones) não fica para sempre: 7 dias bastam para reprocessar um evento que falhou.
Schedule::command('app:purge-waha-events')->dailyAt('03:50')->withoutOverlapping(10);
// A auditoria do sistema guarda IP e e-mail digitado: 365 dias.
Schedule::command('app:purge-audit-logs')->dailyAt('03:55')->withoutOverlapping(10);
// Consulta as Releases do GitHub às 07:40 do horário de exibição; o interruptor é lido na hora de rodar.
Schedule::command('app:check-releases')->dailyAt('07:40')->timezone(config()->string('app.display_timezone'))->when(fn (): bool => UpdateSettings::checkEnabled())->withoutOverlapping(10);
// Fecha, devolve ou avisa a atualização do sistema que ficou aberta: a trava com backup e restauração não pode ficar presa.
Schedule::command('app:update-watch')->everyMinute()->withoutOverlapping(10);
// Confere a recusa de ligações no WAHA: o app `calls` some se a sessão for recriada fora do painel.
Schedule::command('app:apply-call-policy')->dailyAt('04:05')->withoutOverlapping(10);
Schedule::command('app:recover-messages')->dailyAt('04:15')->withoutOverlapping(10);

// Em segundo plano, para uma rodada lenta não atrasar as demais tarefas do minuto (elas rodam em sequência).
Schedule::command('app:check-sla')->everyMinute()->withoutOverlapping(5)->runInBackground();
