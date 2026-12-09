<x-layouts::app.sidebar :title="$title ?? null">
    <flux:main id="conteudo" tabindex="-1" role="main" class="flex h-[calc(100dvh-3.5rem)] flex-col !p-0 lg:h-dvh">
        <livewire:alerts.banner />
        {{ $slot }}
    </flux:main>
</x-layouts::app.sidebar>
