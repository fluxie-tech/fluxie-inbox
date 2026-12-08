{{-- Vazio: este invólucro sai do caminho (`contents`) e a raiz do transcript, que já centra, vira filha direta da coluna de leitura. --}}
<div @class(['contents' => $empty])>
    @include('livewire.inbox.transcript', ['readonly' => false])
</div>
