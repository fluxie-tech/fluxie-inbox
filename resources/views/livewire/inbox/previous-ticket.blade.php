{{-- A folha do atendimento anterior; o desenho (cabeçalho, transcrição, rodapé) vem na tarefa 87. --}}
<div>
    @if ($ticket)
        <p>{{ $ticket->protocol }}</p>
    @elseif ($ticketId !== null)
        <p role="status">Este atendimento não está disponível.</p>
    @endif
</div>
