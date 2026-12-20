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
use stdClass;

use function assert;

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
        $counts = Contact::query()->toBase()
            ->selectRaw("count(*) filter (where google_synced_at is not null) as synced,
                count(*) filter (where google_auto_at is not null and google_resource_name is not null) as auto_created,
                count(*) filter (where google_pulled_at is not null and name_source = 'google') as pulled,
                count(*) filter (where google_error is not null) as failed")
            ->selectSub(Contact::query()->pendingGoogle()->selectRaw('count(*)'), 'pending')
            ->first();
        assert($counts instanceof stdClass);

        return view('livewire.settings.google-contacts', [
            'connection' => $account->current(),
            'synced' => $counts->synced,
            'pending' => $counts->pending,
            'autoCreated' => $counts->auto_created,
            'pulled' => $counts->pulled,
            'failed' => $counts->failed,
            'lastSync' => Contact::query()->max('google_synced_at'),
        ]);
    }
}
