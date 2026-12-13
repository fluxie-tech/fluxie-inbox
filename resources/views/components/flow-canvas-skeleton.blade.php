{{-- Esqueleto do canvas da Automação enquanto o editor (Rete) monta: três blocos ligados por traços, como o fluxo de verdade. Entra depois de 300 ms (.pending-skeleton) para não piscar quando o editor monta rápido. Escondido do leitor de tela: quem avisa é o role="status" do editor. --}}
<div x-cloak x-show="loading" data-skeleton aria-hidden="true" {{ $attributes->class('pending-skeleton skeleton-fade pointer-events-none absolute inset-0 flex items-center gap-6 overflow-hidden bg-canvas px-16') }}>
    @foreach ([['w-44', 'h-20'], ['w-52', 'h-28'], ['w-44', 'h-20']] as [$w, $h])
        @unless ($loop->first)
            <div class="skeleton h-1 w-10 shrink-0"></div>
        @endunless
        <div class="skeleton {{ $w }} {{ $h }} shrink-0 rounded-lg"></div>
    @endforeach
</div>
