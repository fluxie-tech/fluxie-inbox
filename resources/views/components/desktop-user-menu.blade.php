<flux:dropdown position="bottom" align="start">
    {{-- Recolhido só sobra o avatar: o nome vem do aria-label e o tooltip só aparece no trilho (como nos itens do menu). --}}
    <flux:tooltip position="right" class="block min-w-0">
        <flux:sidebar.profile
            :name="auth()->user()->name"
            icon:trailing="chevrons-up-down"
            aria-label="Conta de {{ auth()->user()->name }}"
            data-test="sidebar-menu-button"
        >
            <x-slot:avatar>
                <x-avatar :src="auth()->user()->avatarUrl()" :name="auth()->user()->name" shape="round" size="sm" decorative />
            </x-slot:avatar>
        </flux:sidebar.profile>
        <flux:tooltip.content class="not-in-data-flux-sidebar-collapsed-desktop:hidden cursor-default">Conta de {{ auth()->user()->name }}</flux:tooltip.content>
    </flux:tooltip>

    <flux:menu>
        <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
            <x-avatar :src="auth()->user()->avatarUrl()" :name="auth()->user()->name" shape="round" decorative />
            <div class="grid flex-1 text-start text-sm leading-tight">
                <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
            </div>
        </div>
        <flux:menu.separator />
        <flux:menu.radio.group>
            <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                Minha conta
            </flux:menu.item>
        </flux:menu.radio.group>
        <flux:menu.separator />
        <x-appearance-switcher />
        <flux:menu.separator />
        <flux:menu.radio.group>
            <form method="POST" action="{{ route('logout') }}" class="w-full">
                @csrf
                <flux:menu.item
                    as="button"
                    type="submit"
                    icon="arrow-right-start-on-rectangle"
                    class="w-full cursor-pointer"
                    data-test="logout-button"
                >
                    Sair
                </flux:menu.item>
            </form>
        </flux:menu.radio.group>
    </flux:menu>
</flux:dropdown>
