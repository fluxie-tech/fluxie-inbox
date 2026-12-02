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
        return view('livewire.settings.google-contacts', [
            'connection' => $account->current(),
            'synced' => Contact::query()->whereNotNull('google_synced_at')->count(),
            // Editado e ainda não enviado (ou alterado depois do último envio).
            'pending' => Contact::query()->pendingGoogle()->count(),
            'autoCreated' => Contact::query()->whereNotNull('google_auto_at')->whereNotNull('google_resource_name')->count(),
            'pulled' => Contact::query()->whereNotNull('google_pulled_at')->where('name_source', 'google')->count(),
            'failed' => Contact::query()->whereNotNull('google_error')->count(),
        ]);
    }
}
