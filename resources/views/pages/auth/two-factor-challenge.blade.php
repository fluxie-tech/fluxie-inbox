<x-layouts::auth title="Duas etapas">
    <div class="flex flex-col gap-6">
        <div
            class="relative w-full h-auto"
            x-cloak
            x-data="twoFactorChallenge(@js($errors->has('recovery_code')))"
        >
            <div x-show="!showRecoveryInput">
                <x-auth-header
                    title="Duas etapas"
                    description="Digite o código de 6 dígitos do app autenticador"
                />
            </div>

            <div x-show="showRecoveryInput">
                <x-auth-header
                    title="Código de recuperação"
                    description="Digite um dos códigos de recuperação que você guardou"
                />
            </div>

            <form method="POST" action="{{ route('two-factor.login.store') }}">
                @csrf

                <div class="space-y-5 text-center">
                    <div x-show="!showRecoveryInput">
                        <div class="flex items-center justify-center my-5" x-ref="otp">
                            <flux:otp
                                x-model="code"
                                length="6"
                                name="code"
                                label="Código do app autenticador"
                                label:sr-only
                                class="mx-auto"
                             />
                        </div>
                    </div>

                    <div x-show="showRecoveryInput">
                        <div class="my-5">
                            <flux:input
                                label="Código de recuperação"
                                label:sr-only
                                type="text"
                                name="recovery_code"
                                x-ref="recovery_code"
                                x-bind:required="showRecoveryInput"
                                autocomplete="one-time-code"
                                x-model="recovery_code"
                            />
                        </div>
                    </div>

                    <flux:button
                        variant="primary"
                        type="submit"
                        class="w-full"
                    >
                        Continuar
                    </flux:button>
                </div>

                <div class="mt-5 text-center">
                    <flux:button type="button" size="sm" variant="subtle" x-show="!showRecoveryInput" @click="toggleInput()">Usar código de recuperação</flux:button>
                    <flux:button type="button" size="sm" variant="subtle" x-show="showRecoveryInput" @click="toggleInput()">Usar código do app autenticador</flux:button>
                </div>
            </form>
        </div>
    </div>
</x-layouts::auth>
