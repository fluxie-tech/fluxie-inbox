<x-layouts::app.sidebar :title="$title ?? null">
    <flux:main id="conteudo" role="main" tabindex="-1" class="focus:outline-none" data-page-layout>
        <livewire:alerts.banner :inset="true" />
        {{ $slot }}
    </flux:main>
</x-layouts::app.sidebar>
