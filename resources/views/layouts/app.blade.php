<x-layouts::app.sidebar :title="$title ?? null">
    <flux:main id="conteudo" role="main" tabindex="-1" class="max-lg:pb-[calc(1.5rem+var(--bottom-bar-h))] focus:outline-none" data-page-layout>
        <livewire:alerts.banner :inset="true" />
        {{ $slot }}
    </flux:main>
</x-layouts::app.sidebar>
