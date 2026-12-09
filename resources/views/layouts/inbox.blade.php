<x-layouts::app.sidebar :title="$title ?? null">
    <flux:main id="conteudo" role="main" tabindex="-1" class="flex h-[calc(100dvh-3.5rem)] flex-col !p-0 focus:outline-none lg:h-dvh">
        <livewire:alerts.banner />
        {{ $slot }}
    </flux:main>
</x-layouts::app.sidebar>
