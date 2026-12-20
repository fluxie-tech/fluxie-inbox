<?php

use App\Livewire\Concerns\ReceivesAvatar;
use App\Models\User;
use App\Services\Media\AvatarImage;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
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

        Flux::toast(variant: 'success', text: __('Profile updated.'), duration: 6000);
        // O Salvar some depois de salvar: o foco vai para o título do cartão, e não para o body.
        $this->dispatch('focus-element', id: 'profile-title');
    }

    public function saveAvatar(): void
    {
        Auth::user()->setAvatar($this->avatarWebp(AvatarImage::SIZE_PERSON));
    }

    public function removeAvatar(): void
    {
        Auth::user()->clearAvatar();
    }
}; ?>

<section class="w-full">
    <x-pages::settings.layout route="profile.edit" :heading="__('Profile')" :subheading="__('Update your name and email address')">
        <div class="space-y-5">
            {{-- Instalado, o app abre em tela cheia, sem a barra do navegador, que encolhe e estica a tela (resources/js/install-tip.js). Some quando já está instalado ou o navegador não instala. --}}
            <div x-data="installTip" x-show="shown" x-cloak data-test="install-tip">
                <x-panel title="Instale o app no celular">
                    <div class="space-y-3 p-4 text-sm text-ink-2">
                        <p>Instalado, o atendimento abre em tela cheia, como um app, sem a barra do navegador.</p>
                        <p x-show="ios">No Safari, toque em Compartilhar e depois em “Adicionar à Tela de Início”.</p>
                        <flux:button x-show="prompt" type="button" size="sm" variant="primary" icon="arrow-down-tray" x-on:click="install" data-test="install-app">Instalar o app</flux:button>
                    </div>
                </x-panel>
            </div>

            <x-panel title="Dados da conta" title-id="profile-title" focusable>
                <div class="border-b border-line p-4">
                    <x-avatar-uploader model="photo" action="saveAvatar" :current="auth()->user()->avatarUrl()" :name="auth()->user()->name" shape="round" size="2xl">
                        @if (auth()->user()->avatar_path)
                            <flux:button size="sm" type="button" variant="ghost" icon="trash" wire:click="removeAvatar" data-confirm="Remover a sua foto?" data-confirm-label="Remover" data-confirm-tone="danger" class="hover:text-danger! focus-visible:text-danger!">Remover</flux:button>
                        @endif
                    </x-avatar-uploader>
                </div>

                <form wire:submit="updateProfileInformation">
                    <div class="grid gap-4 p-4 md:grid-cols-2">
                        <flux:input wire:model="name" :label="__('Name')" type="text" required autofocus autocomplete="name" />

                        <flux:input wire:model="email" :label="__('Email')" type="email" required autocomplete="email" />
                    </div>

                    {{-- Só aparece depois de uma alteração (wire:dirty); o foco fica no campo. --}}
                    <div data-panel-footer wire:dirty.class.remove="hidden" wire:target="name,email" class="hidden border-t border-line px-4 py-3">
                        <flux:button variant="primary" type="submit" size="sm" data-test="update-profile-button">
                            {{ __('Save') }}
                        </flux:button>
                    </div>
                </form>
            </x-panel>
        </div>
    </x-pages::settings.layout>
</section>
