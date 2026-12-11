<x-layouts::auth :title="__('Entrar')">
    <div class="flex flex-col gap-6">
        <div class="flex flex-col gap-1">
            <h1 class="text-xl font-semibold tracking-tight">Entrar</h1>
            <p class="text-sm text-ink-2">Use o acesso criado pelo administrador</p>
        </div>

        <x-auth-session-status class="text-center" :status="session('status')" />

        {{-- Erro de credencial no topo do cartão: o texto não diz qual campo errou, então nenhum campo fica marcado nem repete a mensagem (error:message vazio). --}}
        @php
            $erro = $errors->first();
            $errors = new \Illuminate\Support\ViewErrorBag;
        @endphp

        @if ($erro)
            <div role="alert" class="flex items-start gap-2 rounded-lg bg-danger-soft px-3 py-2 text-sm text-danger">
                <flux:icon.exclamation-circle variant="mini" class="mt-0.5 shrink-0" />
                <p>{{ $erro }}</p>
            </div>
        @endif

        <form method="POST" action="{{ route('login.store') }}" class="flex flex-col gap-4">
            @csrf

            <flux:input
                name="email"
                label="E-mail"
                type="email"
                :value="old('email')"
                autocomplete="email"
                autofocus
                required
                error:message=""
            />

            <flux:input
                name="password"
                label="Senha"
                type="password"
                autocomplete="current-password"
                required
                viewable
                error:message=""
            />

            {{-- No toque a linha inteira tem 44 px (regra `data-remember-field` no app.css); no mouse o rótulo leva min-h-6 (24 px, WCAG 2.5.8). --}}
            <flux:field variant="inline" class="items-center" data-remember-field>
                <flux:checkbox name="remember" :checked="old('remember')" class="text-sm" />
                <flux:label class="min-h-6">Manter conectado</flux:label>
            </flux:field>

            <flux:button variant="primary" type="submit" class="w-full" data-test="login-button">
                Entrar
            </flux:button>
        </form>

        <x-passkey-verify separator="ou" separator-first />

        <div class="flex flex-col gap-1 border-t border-line pt-5" data-auth-help>
            <p class="text-xs font-semibold text-ink">Sem acesso?</p>
            <p class="text-xs leading-relaxed text-ink-3">
                O acesso é criado pelo administrador. Precisa de um novo? Fale com {{ \App\Support\AccessContact::firstName() ?? 'o administrador do sistema' }}.
            </p>
        </div>
    </div>
</x-layouts::auth>
