<?php

use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Livewire\Attributes\Title;
use Livewire\Component;
/* @chisel-passkeys */
use Laravel\Passkeys\Actions\DeletePasskey;
use Livewire\Attributes\Locked;
/* @end-chisel-passkeys */
/* @chisel-2fa */
use Livewire\Attributes\On;
/* @end-chisel-2fa */

new #[Title('Segurança')] class extends Component {

    /** Conta os envios da troca de senha: a wire:key do erro de `x-password-rules` muda só a cada envio, não a cada render. */
    public int $attempt = 0;

    public string $current_password = '';
    public string $password = '';
    public string $password_confirmation = '';

    /* @chisel-2fa */
    public bool $canManageTwoFactor;

    public bool $twoFactorEnabled;

    public bool $requiresConfirmation;
    /* @end-chisel-2fa */

    /* @chisel-passkeys */
    #[Locked]
    public bool $canManagePasskeys;

    #[Locked]
    public array $passkeys = [];

    /* @end-chisel-passkeys */

    /**
     * Mount the component.
     */
    public function mount(DisableTwoFactorAuthentication $disableTwoFactorAuthentication): void
    {
        /* @chisel-2fa */
        $this->canManageTwoFactor = Features::canManageTwoFactorAuthentication();

        if ($this->canManageTwoFactor) {
            if (Fortify::confirmsTwoFactorAuthentication() && is_null(auth()->user()->two_factor_confirmed_at)) {
                $disableTwoFactorAuthentication(auth()->user());
            }

            $this->twoFactorEnabled = auth()->user()->hasEnabledTwoFactorAuthentication();
            $this->requiresConfirmation = Features::optionEnabled(Features::twoFactorAuthentication(), 'confirm');
        }
        /* @end-chisel-2fa */

        /* @chisel-passkeys */
        $this->canManagePasskeys = Features::canManagePasskeys();

        if ($this->canManagePasskeys) {
            $this->loadPasskeys();
        }
        /* @end-chisel-passkeys */
    }

    /**
     * Update the password for the currently authenticated user.
     */
    public function updatePassword(): void
    {
        $this->attempt++;

        try {
            $validated = $this->validate([
                'current_password' => ['required', 'string', 'current_password'],
                'password' => ['required', 'string', Password::default(), 'confirmed'],
            ]);
        } catch (ValidationException $e) {
            // Só some o que errou: quem acertou a senha atual não precisa digitá-la de novo por causa da nova.
            if ($e->validator->errors()->has('current_password')) {
                $this->reset('current_password');
            }

            if ($e->validator->errors()->has('password')) {
                $this->reset('password', 'password_confirmation');
            }

            throw $e;
        }

        Auth::user()->update([
            'password' => $validated['password'],
        ]);

        $this->reset('current_password', 'password', 'password_confirmation');

        Flux::toast(variant: 'success', text: __('Password updated.'), duration: 6000);
        $this->dispatch('password-updated');
    }

    /* @chisel-passkeys */
    /**
     * Load the user's passkeys.
     */
    public function loadPasskeys(): void
    {
        $this->passkeys = auth()->user()->passkeys()
            ->select(['id', 'name', 'credential', 'created_at', 'last_used_at'])
            ->latest()
            ->get()
            ->map(fn ($passkey) => [
                'id' => $passkey->id,
                'name' => $passkey->name,
                'authenticator' => $passkey->authenticator,
                'created_at_diff' => $this->ago($passkey->created_at),
                'last_used_at_diff' => $passkey->last_used_at ? $this->ago($passkey->last_used_at) : null,
            ])
            ->toArray();
    }

    /**
     * Delete one of the user's passkeys (the confirmation comes from the page, before the click is sent).
     */
    public function deletePasskey(int $passkeyId, DeletePasskey $deletePasskey): void
    {
        $passkey = auth()->user()->passkeys()->findOrFail($passkeyId);

        $deletePasskey(auth()->user(), $passkey);

        $this->loadPasskeys();

        Flux::toast(variant: 'success', text: 'Chave de acesso removida.', duration: 6000);
        // A lixeira clicada sai da tela: o foco vai para o título do cartão.
        $this->dispatch('focus-element', id: 'passkeys-title');
    }

    /** "agora" para menos de um minuto (também com o relógio do servidor adiantado); depois, o texto do Carbon ("há 3 minutos"). */
    private function ago(\Carbon\CarbonInterface $moment): string
    {
        return $moment->diffInSeconds(now(), false) < 60 ? 'agora' : $moment->diffForHumans();
    }
    /* @end-chisel-passkeys */

    /* @chisel-2fa */
    /**
     * Handle the two-factor authentication enabled event.
     */
    #[On('two-factor-enabled')]
    public function onTwoFactorEnabled(): void
    {
        $this->twoFactorEnabled = true;
    }

    /**
     * Disable two-factor authentication for the user.
     */
    public function disable(DisableTwoFactorAuthentication $disableTwoFactorAuthentication): void
    {
        $disableTwoFactorAuthentication(auth()->user());

        $this->twoFactorEnabled = false;

        Flux::toast(variant: 'success', text: 'Duas etapas desligadas.', duration: 6000);
        // O botão clicado sai da tela: o foco vai para o título do cartão.
        $this->dispatch('focus-element', id: 'two-factor-title');
    }
    /* @end-chisel-2fa */
}; ?>

<section class="w-full">
    <x-pages::settings.layout route="security.edit" :heading="__('Security settings')" subheading="Senha e formas de entrar na sua conta.">
        <div class="grid gap-5">
            <x-panel title="Senha" subtitle="Use uma senha longa e aleatória para manter a conta segura.">
                <div class="px-4 py-2">
                    <x-disclosure title="Trocar senha" :open="false" x-data="detailsClose" x-on:password-updated.window="close">
                        <form method="POST" wire:submit="updatePassword" class="grid gap-4 pt-2 pb-3">
                            <flux:input
                                wire:model="current_password"
                                aria-describedby="current-password-error"
                                error:id="current-password-error"
                                :label="__('Current password')"
                                type="password"
                                required
                                autocomplete="current-password"
                                viewable
                            />
                            <flux:input
                                wire:model="password"
                                id="new-password"
                                aria-describedby="new-password-rules new-password-error"
                                error:name="none"
                                :label="__('New password')"
                                type="password"
                                required
                                autocomplete="new-password"
                                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                                viewable
                            />
                            <x-password-rules for="new-password" :attempt="$attempt" />
                            <flux:input
                                wire:model="password_confirmation"
                                :label="__('Confirm password')"
                                type="password"
                                required
                                autocomplete="new-password"
                                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                                viewable
                            />

                            <div class="flex items-center gap-3">
                                <flux:button variant="primary" type="submit" size="sm" data-test="update-password-button">
                                    {{ __('Save') }}
                                </flux:button>
                            </div>
                        </form>
                    </x-disclosure>
                </div>
            </x-panel>

            {{-- @chisel-2fa --}}
            @if ($canManageTwoFactor)
                <x-panel title="Duas etapas" title-id="two-factor-title" focusable subtitle="Além da senha, o login pede um código do seu celular.">
                    <x-slot:actions>
                        {{-- O estado vai por selo e texto, nunca só pela cor. --}}
                        @if ($twoFactorEnabled)
                            <x-status-badge tone="ok">Ligada</x-status-badge>
                        @else
                            <x-status-badge tone="neutral">Desligada</x-status-badge>
                        @endif
                    </x-slot:actions>

                    <div class="space-y-4 p-4 text-sm" wire:cloak>
                        @if ($twoFactorEnabled)
                            <p class="text-ink-2">{{ __('You will be prompted for a secure, random pin during login, which you can retrieve from the TOTP-supported application on your phone.') }}</p>

                            <div class="flex justify-start">
                                <flux:button variant="danger" size="sm" wire:click="disable" data-confirm="Desligar as duas etapas? A conta volta a pedir só a senha para entrar." data-confirm-label="Desligar" data-confirm-tone="danger">
                                    Desligar as duas etapas
                                </flux:button>
                            </div>

                            <livewire:pages::settings.two-factor.recovery-codes :$requiresConfirmation />
                        @else
                            {{-- ink-2: o zinc-400 do variant="subtle" dá 2,6:1 no claro. --}}
                            <p class="text-ink-2">
                                {{ __('When you enable two-factor authentication, you will be prompted for a secure pin during login. This pin can be retrieved from a TOTP-supported application on your phone.') }}
                            </p>

                            <flux:modal.trigger name="two-factor-setup-modal">
                                <flux:button variant="primary" size="sm" wire:click="$dispatch('start-two-factor-setup')">
                                    Ligar as duas etapas
                                </flux:button>
                            </flux:modal.trigger>

                            <livewire:pages::settings.two-factor-setup-modal :requires-confirmation="$requiresConfirmation" />
                        @endif
                    </div>
                </x-panel>
            @endif
            {{-- @end-chisel-2fa --}}

            {{-- @chisel-passkeys --}}
            @if ($canManagePasskeys)
                <x-panel title="Chaves de acesso" title-id="passkeys-title" focusable subtitle="Entre sem senha, com a biometria ou o PIN do aparelho.">
                    <div class="text-sm" wire:cloak>
                        @forelse ($passkeys as $passkey)
                            <div class="flex items-center justify-between gap-3 border-b border-line px-4 py-3">
                                <div class="flex min-w-0 items-center gap-3">
                                    <div class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-muted">
                                        <flux:icon.key class="size-4 text-ink-3" />
                                    </div>
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <p class="break-words font-semibold text-ink">{{ $passkey['name'] }}</p>
                                            @if ($passkey['authenticator'])
                                                <flux:badge size="sm">{{ $passkey['authenticator'] }}</flux:badge>
                                            @endif
                                        </div>
                                        <p class="text-xs text-ink-3">
                                            Criada {{ $passkey['created_at_diff'] }}
                                            <span class="mx-1">/</span>
                                            {{ $passkey['last_used_at_diff'] ? 'Último uso '.$passkey['last_used_at_diff'] : 'Nunca usada' }}
                                        </p>
                                    </div>
                                </div>

                                <flux:button
                                    variant="ghost"
                                    size="sm"
                                    icon="trash"
                                    icon:variant="outline"
                                    wire:click="deletePasskey({{ $passkey['id'] }})"
                                    data-confirm="Remover a chave de acesso &quot;{{ $passkey['name'] }}&quot;? Você não poderá mais usá-la para entrar."
                                    data-confirm-label="Remover"
                                    data-confirm-tone="danger"
                                    aria-label="Remover a chave de acesso {{ $passkey['name'] }}"
                                    class="hover:text-danger! focus-visible:text-danger!"
                                />
                            </div>
                        @empty
                            <x-empty-state compact icon="key" title="Nenhuma chave de acesso ainda" description="Adicione uma para entrar sem senha." class="border-b border-line" />
                        @endforelse

                        <div class="px-4 py-3">
                            <x-passkey-registration />
                        </div>
                    </div>
                </x-panel>
            @endif
            {{-- @end-chisel-passkeys --}}
        </div>
    </x-pages::settings.layout>
</section>
