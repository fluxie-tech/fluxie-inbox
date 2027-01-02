{{-- Modal Encerrar (440 px). Sempre no DOM com a conversa aberta, para o Flux achar o diálogo; o conteúdo só existe com o painel aberto (`$panel`), quando o componente entrega `$ticket`, `$closeReasons` e `$summaryRequired` (`$closeReasonId` e `$closeSummary` são propriedades públicas). Abrir, fechar e o toast são do Inbox.php; foco preso, Esc e foco de volta ao botão Encerrar são do <dialog>; Esc não descarta o resumo digitado (resources/js/inbox-modal.js). --}}
<flux:modal name="close" wire:key="panel-close" class="w-[440px] max-w-[calc(100vw-2rem)] inbox-modal sheet">
    @if ($panel === 'close')
        @php
            $card = 'flex min-w-0 cursor-pointer items-center gap-3 rounded-lg border border-line-strong bg-surface px-3 py-2 text-sm text-ink has-checked:border-accent has-checked:bg-accent-soft forced-colors:has-checked:outline-4 forced-colors:has-checked:outline-[Highlight] has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-accent-content';
        @endphp
        <form wire:submit="close" x-data="inboxModal" data-releases-panel class="space-y-5 transition-opacity data-loading:pointer-events-none data-loading:opacity-60">
            <div>
                <flux:heading level="2" size="lg" id="close-title">Encerrar a conversa com {{ $ticket->contact->label() }}?</flux:heading>
                <flux:subheading>{{ $ticket->protocol }}</flux:subheading>
            </div>

            <fieldset class="min-w-0">
                <legend class="mb-2 text-sm font-medium text-ink">Motivo do encerramento</legend>
                <div class="space-y-2">
                    @foreach ($closeReasons as $closeReason)
                        <label wire:key="close-reason-{{ $closeReason->id }}" class="{{ $card }}">
                            <input type="radio" name="close-reason" value="{{ $closeReason->id }}" class="size-4 accent-accent" wire:model.live="closeReasonId" @if ($loop->first) autofocus @endif>
                            <span class="min-w-0 font-medium break-words">{{ $closeReason->name }}</span>
                        </label>
                    @endforeach
                </div>
                <flux:error name="closeReasonId" />
            </fieldset>

            <flux:textarea wire:model="closeSummary" name="closeSummary" rows="3" resize="vertical" label="Resumo do atendimento" placeholder="O que foi pedido e o que ficou combinado" maxlength="500" :description:trailing="($summaryRequired ? 'Obrigatório para este motivo.' : 'Opcional para este motivo.').' Aparece no histórico do contato e na auditoria.'" />

            <p class="text-sm text-ink-3">O cliente não recebe aviso. Se ele escrever de novo, abre outra conversa, com outro protocolo.</p>

            <p role="status" x-text="warning" class="text-sm text-warn empty:hidden"></p>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button type="button" size="sm" variant="subtle">Cancelar</flux:button>
                </flux:modal.close>
                <flux:button type="submit" size="sm" variant="primary" :disabled="$closeReasonId === ''">Encerrar</flux:button>
            </div>
        </form>
        {{-- Irmão do formulário, que não tem `aria-busy`: ele guarda regiões vivas (o aviso de rascunho) e o leitor de tela poderia segurar os avisos. --}}
        <p role="status" class="sr-only"><span wire:loading wire:target="close">Encerrando…</span></p>
    @endif
</flux:modal>
