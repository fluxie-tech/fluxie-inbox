<?php

namespace App\Livewire\Settings;

use App\Enums\AuditAction;
use App\Enums\UserRole;
use App\Livewire\Concerns\ReceivesAvatar;
use App\Models\User;
use App\Services\Audit\Auditor;
use App\Services\Inbox\Signature;
use App\Services\Media\AvatarImage;
use App\Settings\CompanySettings;
use App\Support\WhatsAppText;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

use function assert;
use function implode;

#[Title('Empresa')]
class Company extends Component
{
    use ReceivesAvatar;

    public string $name = '';

    public bool $signatureEnabled = true;

    public string $signatureTemplate = '';

    public string $signaturePosition = 'inicio';

    /** Vem do select como texto: '' é o automático, senão o id do admin. */
    public string $accessContactUserId = '';

    public string $accentPalette = '';

    public bool $saved = false;

    public function saveLogo(): void
    {
        $this->authorize('admin');

        CompanySettings::setLogo($this->avatarWebp(AvatarImage::SIZE_LOGO));
    }

    /** Grava ao escolher; o ouvinte do bundle troca o `data-accent` do <html> sem recarregar. */
    public function updatedAccentPalette(): void
    {
        $this->authorize('admin');

        $this->validateOnly('accentPalette', ['accentPalette' => ['required', Rule::in(CompanySettings::accentPaletteValues())]], ['accentPalette.*' => 'Escolha uma das cores.']);

        $before = CompanySettings::accentPalette();

        CompanySettings::setAccentPalette($this->accentPalette);
        $palette = CompanySettings::accentPalette();

        if ($palette !== $before) {
            Auditor::record(AuditAction::AccentPaletteUpdated, auth()->user(), $palette->label());
        }

        $this->dispatch('accent-changed', palette: $this->accentPalette, themeColor: $palette->themeColor());
    }

    public function removeLogo(): void
    {
        $this->authorize('admin');

        CompanySettings::clearLogo();
    }

    public function mount(): void
    {
        $this->authorize('admin');

        $this->name = CompanySettings::name();
        $this->accentPalette = CompanySettings::accentPalette()->value;
        $this->signatureEnabled = CompanySettings::signatureEnabled();
        $this->signatureTemplate = CompanySettings::signatureTemplate();
        $this->signaturePosition = CompanySettings::signaturePosition();
        $saved = CompanySettings::accessContactUserId();
        $this->accessContactUserId = $saved !== null && $this->admins()->contains('id', $saved) ? (string) $saved : '';
    }

    public function save(): void
    {
        $this->authorize('admin');

        $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'signatureTemplate' => ['required', 'string', 'max:300'],
            'signaturePosition' => ['required', 'in:'.implode(',', CompanySettings::POSITIONS)],
            'accessContactUserId' => ['integer', Rule::exists('users', 'id')->where('active', true)->where('role', UserRole::ADMIN->value)],
        ], [
            'name.required' => 'Informe o nome da empresa.',
            'name.max' => 'O nome pode ter até 120 caracteres.',
            'signatureTemplate.required' => 'Escreva o modelo da assinatura ou desligue a assinatura.',
            'signatureTemplate.max' => 'O modelo pode ter até 300 caracteres.',
            'accessContactUserId.*' => 'Escolha um administrador ativo.',
        ]);

        $contactId = $this->accessContactUserId === '' ? null : (int) $this->accessContactUserId;
        $before = CompanySettings::accessContactUserId();

        CompanySettings::save([
            'name' => $this->name,
            'signatureEnabled' => $this->signatureEnabled,
            'signatureTemplate' => $this->signatureTemplate,
            'signaturePosition' => $this->signaturePosition,
            'accessContactUserId' => $contactId,
        ]);

        if ($contactId !== $before) {
            Auditor::record(AuditAction::AccessContactUpdated, auth()->user(), $contactId === null ? 'automático' : User::query()->findOrFail($contactId)->name);
        }

        $this->saved = true;
    }

    /** Qualquer edição depois de salvar tira o "Salvo." da tela. */
    public function updated(): void
    {
        $this->saved = false;
    }

    /** @return Collection<int, User> */
    private function admins(): Collection
    {
        return User::query()->where('active', true)->where('role', UserRole::ADMIN->value)->orderBy('name')->get(['id', 'name']);
    }

    /** Como a assinatura aparece numa mensagem de exemplo, com o nome de quem está editando; desligada, a mensagem sai sem ela. */
    private function preview(): HtmlString
    {
        $user = auth()->user();
        assert($user instanceof User);
        $signature = $this->signatureEnabled ? Signature::render($this->signatureTemplate, $user->name, 'Comercial', $this->name) : '';
        $sample = 'Bom dia! Tudo bem?';

        return WhatsAppText::html($signature === '' ? $sample : Signature::place($sample, $signature, $this->signaturePosition));
    }

    public function render(): View
    {
        return view('livewire.settings.company', ['admins' => $this->admins(), 'preview' => $this->preview()]);
    }
}
