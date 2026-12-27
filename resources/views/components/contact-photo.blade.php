@props(['contact'])

{{-- Avatar da ficha: o clique mostra a foto no tamanho que o WhatsApp entrega (640 px). É a mesma imagem do avatar, já no cache do navegador. Sem foto, ou se ela não carregar, é só o avatar. --}}
@if ($contact->avatarUrl() === null)
    <x-avatar {{ $attributes }} :name="$contact->label()" shape="round" decorative />
@else
    <flux:modal class="w-[min(40rem,calc(100vw-2rem),calc(100dvh-6rem))] max-w-none overflow-hidden p-0! inbox-modal">
        <x-slot:trigger>
            {{-- O `error` da imagem não borbulha: chega pela captura. O `modal-open` solta o foco preso da folha de detalhes (ticket-details.js). --}}
            <button type="button" aria-label="Ampliar foto de {{ $contact->label() }}" x-data="{ failed: false }" x-on:error.capture="failed = true" x-bind:disabled="failed" x-on:click="$dispatch('modal-open')" class="block cursor-zoom-in rounded-full disabled:cursor-auto">
                <x-avatar {{ $attributes }} :src="$contact->avatarUrl()" :name="$contact->label()" shape="round" decorative />
            </button>
        </x-slot:trigger>

        {{-- O `inboxModal` dá ao diálogo o nome do h2, e o `autofocus` leva o foco para dentro dele (o Flux não faz nenhum dos dois). --}}
        <div x-data="inboxModal" tabindex="-1" autofocus class="outline-none">
            <h2 id="contact-photo-{{ $contact->id }}" class="truncate py-5 ps-4 pe-14 text-base font-semibold text-ink">{{ $contact->label() }}</h2>
            <img src="{{ $contact->avatarUrl() }}" alt="Foto de {{ $contact->label() }}" loading="lazy" class="aspect-square w-full bg-muted object-cover">
        </div>
    </flux:modal>
@endif
