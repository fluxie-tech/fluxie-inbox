<?php

use App\Livewire\Concerns\ReceivesAvatar;
use App\Models\User;
use App\Services\Media\AvatarImage;
/* @chisel-email-verification */
use Illuminate\Contracts\Auth\MustVerifyEmail;
/* @end-chisel-email-verification */
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Perfil')] class extends Component {
    use ReceivesAvatar;

    public string $name = '';
    public string $email = '';

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $this->name = Auth::user()->name;
        $this->email = Auth::user()->email;
    }

    /**
     * Update the profile information for the currently authenticated user.
     */
    public function updateProfileInformation(): void
    {
        $user = Auth::user();

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)->ignore($user->id)],
        ]);

        $user->fill($validated);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        Flux::toast(variant: 'success', text: __('Profile updated.'));
    }

    public function saveAvatar(): void
    {
        Auth::user()->setAvatar($this->avatarWebp(AvatarImage::SIZE_PERSON));
    }

    public function removeAvatar(): void
    {
        Auth::user()->clearAvatar();
    }

    /* @chisel-email-verification */
    /**
     * Send an email verification notification to the current user.
     */
    public function resendVerificationNotification(): void
    {
        $user = Auth::user();

        if ($user->hasVerifiedEmail()) {
            $this->redirectIntended(default: route('inbox', absolute: false));

            return;
        }

        $user->sendEmailVerificationNotification();

        Session::flash('status', 'verification-link-sent');
    }

    #[Computed]
    public function hasUnverifiedEmail(): bool
    {
        return Auth::user() instanceof MustVerifyEmail && ! Auth::user()->hasVerifiedEmail();
    }

    #[Computed]
    public function showDeleteUser(): bool
    {
        return ! Auth::user() instanceof MustVerifyEmail
            || (Auth::user() instanceof MustVerifyEmail && Auth::user()->hasVerifiedEmail());
    }
    /* @end-chisel-email-verification */
}; ?>

<section class="w-full">
    <x-pages::settings.layout route="profile.edit" :heading="__('Profile')" :subheading="__('Update your name and email address')">
        <div class="space-y-5">
            <x-panel title="Dados da conta">
                <div class="border-b border-line p-4">
                    <x-avatar-uploader model="photo" action="saveAvatar" :current="auth()->user()->avatarUrl()" :name="auth()->user()->name" shape="round">
                        @if (auth()->user()->avatar_path)
                            <flux:button size="sm" type="button" variant="ghost" icon="trash" wire:click="removeAvatar" data-confirm="Remover a sua foto?" data-confirm-label="Remover" data-confirm-tone="danger" class="hover:text-danger! focus-visible:text-danger!">Remover</flux:button>
                        @endif
                    </x-avatar-uploader>
                </div>

                <form wire:submit="updateProfileInformation">
                    <div class="grid gap-4 p-4 md:grid-cols-2">
                        <flux:input wire:model="name" :label="__('Name')" type="text" required autofocus autocomplete="name" />

                        <div>
                            <flux:input wire:model="email" :label="__('Email')" type="email" required autocomplete="email" />

                            {{-- @chisel-email-verification --}}
                            @if ($this->hasUnverifiedEmail)
                                <div>
                                    <flux:text class="mt-4">
                                        {{ __('Your email address is unverified.') }}

                                        <flux:link class="text-sm cursor-pointer" wire:click.prevent="resendVerificationNotification">
                                            {{ __('Click here to re-send the verification email.') }}
                                        </flux:link>
                                    </flux:text>

                                    @if (session('status') === 'verification-link-sent')
                                        <flux:text class="mt-2 font-medium !text-ok">
                                            {{ __('A new verification link has been sent to your email address.') }}
                                        </flux:text>
                                    @endif
                                </div>
                            @endif
                            {{-- @end-chisel-email-verification --}}
                        </div>
                    </div>

                    <div data-panel-footer class="flex items-center gap-3 border-t border-line px-4 py-3">
                        <flux:button variant="primary" type="submit" size="sm" data-test="update-profile-button">
                            {{ __('Save') }}
                        </flux:button>
                    </div>
                </form>
            </x-panel>

            {{-- @chisel-email-verification --}}
            @if ($this->showDeleteUser)
            {{-- @end-chisel-email-verification --}}
                <livewire:pages::settings.delete-user-form />
            {{-- @chisel-email-verification --}}
            @endif
            {{-- @end-chisel-email-verification --}}
        </div>
    </x-pages::settings.layout>
</section>
