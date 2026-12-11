<x-layouts::auth title="Confirmar senha">
    <div class="flex flex-col gap-6">
        <x-auth-header
            title="Confirmar senha"
            description="Para mexer na segurança, confirme sua senha"
        />

        <x-auth-session-status class="text-center" :status="session('status')" />

        <form method="POST" action="{{ route('password.confirm.store') }}" class="flex flex-col gap-4">
            @csrf

            <flux:input
                name="password"
                label="Senha"
                type="password"
                required
                autofocus
                autocomplete="current-password"
                viewable
            />

            <flux:button variant="primary" type="submit" class="w-full" data-test="confirm-password-button">
                Confirmar
            </flux:button>
        </form>

        <x-passkey-verify
            options-route="passkey.confirm-options"
            submit-route="passkey.confirm"
            label="Confirmar com chave de acesso"
            loading-label="Confirmando..."
            separator="ou"
            separator-first
        />
    </div>
</x-layouts::auth>
