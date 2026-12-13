@php
    $number = ['empresa' => 1, 'segmento' => 2, 'canal' => 3][$step];
@endphp

<x-slot:steps>Passo {{ $number }} de 3</x-slot:steps>

<x-slot:actions>
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <flux:button type="submit" variant="ghost" size="sm" icon="arrow-right-start-on-rectangle" data-test="logout-button">Sair</flux:button>
    </form>
</x-slot:actions>

<div class="flex flex-col gap-6" wire:transition.navigate>
    @if ($step === 'empresa')
        <x-auth-header title="Sua empresa" description="O nome e o logotipo aparecem para a equipe." />

        <form wire:submit="saveCompany" class="flex flex-col gap-5">
            <x-avatar-uploader model="photo" action="saveLogo" :current="\App\Settings\CompanySettings::logoUrl()" :name="$name" shape="rounded" single accent>
                @if (\App\Settings\CompanySettings::logoUrl())
                    <flux:button size="sm" type="button" variant="ghost" icon="trash" wire:click="removeLogo" data-confirm="Remover o logotipo da empresa?" data-confirm-label="Remover" data-confirm-tone="danger" class="hover:text-danger! focus-visible:text-danger!">Remover</flux:button>
                @endif
            </x-avatar-uploader>
            <p class="-mt-3 text-xs text-ink-3">Logotipo opcional. Sem ele, usamos a inicial do nome.</p>

            <flux:input label="Nome fantasia" wire:model.live.debounce.250ms="name" name="name" autocomplete="organization" autofocus />

            <flux:button type="submit" variant="primary" class="w-full">Continuar</flux:button>
        </form>
    @elseif ($step === 'segmento')
        <x-auth-header title="Segmento" description="Escolha o modelo para começar." />

        <form wire:submit="chooseSegment($wire.segmentChoice)" class="flex flex-col gap-5">
            <flux:radio.group wire:model="segmentChoice" variant="cards" label="Modelo inicial" class="max-sm:flex-col">
                <flux:radio value="distribuidora" label="Distribuidora" description="Já traz setores, etiquetas e o Atendimento padrão." />
                <flux:radio value="em_branco" label="Em branco" description="Começa sem nada; você monta tudo." />
            </flux:radio.group>

            @error('segment')
                <p class="text-xs text-danger" role="alert">{{ $message }}</p>
            @enderror

            <flux:button type="submit" variant="primary" class="w-full" wire:loading.attr="disabled">Continuar</flux:button>
        </form>
    @else
        <x-auth-header title="Conectar o WhatsApp" description="Cada número tem uma sessão no WAHA." />

        @if ($channel === null)
            <form wire:submit="createChannel" class="flex flex-col gap-4">
                <flux:input wire:model="sessionName" name="sessionName" label="Nome da sessão" placeholder="principal" class:input="font-mono" autocomplete="off" autocapitalize="off" spellcheck="false" />

                <flux:button type="submit" variant="primary" class="w-full" wire:loading.attr="disabled">Criar canal</flux:button>
            </form>
        @else
            <livewire:settings.channel-card :channel="$channel" :compact="true" :key="'channel-'.$channel->id" />
            <p class="text-xs text-ink-3">Quando o número conectar, você vai para a fila automaticamente.</p>
        @endif

        <flux:button type="button" variant="ghost" wire:click="skip" class="w-full">Pular, conecto depois</flux:button>
    @endif
</div>
