<?php

namespace App\Livewire\Settings;

use App\Enums\AuditAction;
use App\Models\Contact;
use App\Services\Audit\Auditor;
use App\Services\Google\GoogleAccount;
use App\Settings\GoogleSettings;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

use function is_numeric;

#[Title('Google Contatos')]
class GoogleContacts extends Component
{
    public bool $autoCreate = false;

    public function mount(): void
    {
        $this->authorize('admin');

        $this->autoCreate = GoogleSettings::autoCreate();
    }

    public function updatedAutoCreate(bool $value): void
    {
        $this->authorize('admin');

        GoogleSettings::setAutoCreate($value);

        Auditor::record(AuditAction::GoogleAutoCreateChanged, auth()->user(), $value ? 'ligado' : 'desligado');
    }

    public function disconnect(GoogleAccount $account): void
    {
        $this->authorize('admin');

        $email = $account->current()?->account_email;

        $account->disconnect();

        Auditor::record(AuditAction::GoogleDisconnected, auth()->user(), $email);
    }

    public function render(GoogleAccount $account): View
    {
        // Uma consulta só; "pendente" é editado e ainda não enviado (ou alterado depois do último envio).
        $counts = collect((array) Contact::query()->toBase()
            ->selectRaw("count(*) filter (where google_synced_at is not null) as synced,
                count(*) filter (where google_auto_at is not null and google_resource_name is not null) as auto_created,
                count(*) filter (where google_pulled_at is not null and name_source = 'google') as pulled,
                count(*) filter (where google_error is not null) as failed")
            ->selectSub(Contact::query()->pendingGoogle()->selectRaw('count(*)'), 'pending')
            ->first())
            ->map(fn (mixed $value): int => is_numeric($value) ? (int) $value : 0);

        return view('livewire.settings.google-contacts', [
            'connection' => $account->current(),
            'synced' => $counts->get('synced', 0),
            'pending' => $counts->get('pending', 0),
            'autoCreated' => $counts->get('auto_created', 0),
            'pulled' => $counts->get('pulled', 0),
            'failed' => $counts->get('failed', 0),
            'lastSync' => Contact::query()->max('google_synced_at'),
        ]);
    }
}
