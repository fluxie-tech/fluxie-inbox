<?php

namespace App\Livewire\Settings;

use App\Console\Commands\PurgeMediaCommand;
use App\Enums\AuditAction;
use App\Models\Message;
use App\Services\Audit\Auditor;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Artisan;
use Livewire\Attributes\Title;
use Livewire\Component;

use function is_numeric;

#[Title('Anexos e retenção')]
class Retention extends Component
{
    public string $result = '';

    public function mount(): void
    {
        $this->authorize('admin');
    }

    /** Enfileira o mesmo expurgo da rotina das 03:30 (com muitos arquivos, no request estouraria o tempo); o texto e os eventos ficam, só o arquivo vai. */
    public function purgeNow(): void
    {
        $this->authorize('admin');

        Artisan::queue('app:purge-media');
        Auditor::record(AuditAction::RetentionPurgeRequested, auth()->user());
        $this->result = 'Expurgo iniciado. Os números desta tela atualizam quando ele terminar; recarregue em instantes.';
    }

    public function render(): View
    {
        // Uma passada só em `messages`: arquivos guardados, bytes e os que passaram do prazo.
        $totals = collect((array) Message::query()->whereNotNull('media_path')->toBase()
            ->selectRaw('count(*) as files, coalesce(sum(media_size), 0) as bytes, count(*) filter (where created_at < ?) as expired', [now()->subDays(PurgeMediaCommand::RETENTION_DAYS)])
            ->first())->map(fn (mixed $value): int => is_numeric($value) ? (int) $value : 0);

        return view('livewire.settings.retention', [
            'days' => PurgeMediaCommand::RETENTION_DAYS,
            'files' => $totals->get('files', 0),
            'bytes' => $totals->get('bytes', 0),
            'expired' => $totals->get('expired', 0),
        ]);
    }
}
