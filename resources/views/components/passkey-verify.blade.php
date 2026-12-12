@props([
    'optionsRoute' => 'passkey.login-options',
    'submitRoute' => 'passkey.login',
    'label' => __('Sign in with a passkey'),
    'loadingLabel' => __('Authenticating...'),
    'separator' => __('Or continue with email'),
    'separatorFirst' => false, // true: o divisor vem antes do botão (Entrar, onde a senha é o primário)
])

@assets
@vite('resources/js/passkeys.js')
@endassets

<div
    x-data="passkeyVerify('{{ route($optionsRoute) }}', '{{ route($submitRoute) }}')"
>
    <template x-if="supported">
        <div>
            @foreach ($separatorFirst ? ['separator', 'button'] : ['button', 'separator'] as $parte)
                @if ($parte === 'button')
                    <div class="grid gap-2">
                        <flux:button
                            variant="outline"
                            icon="finger-print"
                            class="w-full"
                            x-on:click="verify()"
                            x-bind:disabled="loading"
                        >
                            <span x-show="!loading">{{ $label }}</span>
                            <span x-show="loading" x-cloak>{{ $loadingLabel }}</span>
                        </flux:button>
                        <p x-show="error" x-text="error" x-cloak
                           class="text-sm text-center text-danger" role="alert"></p>
                    </div>
                @else
                    <div class="relative {{ $separatorFirst ? 'mb-6' : 'my-6' }}">
                        <div class="absolute inset-0 flex items-center">
                            <div class="w-full border-t border-line"></div>
                        </div>
                        <div class="relative flex justify-center text-xs uppercase">
                            {{-- O fundo do rótulo acompanha o do cartão: abaixo de sm não há cartão (canvas). --}}
                            <span class="px-2 text-ink-3 bg-canvas sm:bg-surface">
                                {{ $separator }}
                            </span>
                        </div>
                    </div>
                @endif
            @endforeach
        </div>
    </template>
</div>
