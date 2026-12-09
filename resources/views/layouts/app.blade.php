<x-layouts::app.sidebar :title="$title ?? null">
    <flux:main id="conteudo" tabindex="-1" role="main" data-page-layout>
        <livewire:alerts.banner :inset="true" />
        {{ $slot }}
    </flux:main>
</x-layouts::app.sidebar>
