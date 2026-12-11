<x-layouts::auth.simple :title="$title ?? null">
    @isset($steps)
        <x-slot:steps>{{ $steps }}</x-slot:steps>
    @endisset
    @isset($actions)
        <x-slot:actions>{{ $actions }}</x-slot:actions>
    @endisset
    {{ $slot }}
</x-layouts::auth.simple>
