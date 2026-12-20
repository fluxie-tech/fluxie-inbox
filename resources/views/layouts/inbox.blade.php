<x-layouts::app.sidebar :title="$title ?? null">
    <flux:main id="conteudo" role="main" tabindex="-1" data-fixed-screen class="flex h-[calc(100dvh-var(--top-bar-h)-var(--bottom-bar-h))] flex-col !p-0 focus:outline-none">
        <livewire:alerts.banner />
        {{ $slot }}
    </flux:main>
</x-layouts::app.sidebar>
