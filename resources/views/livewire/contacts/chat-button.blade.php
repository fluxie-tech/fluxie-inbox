{{-- "Conversar": abre a janela Nova conversa com este contato. Só com telefone de WhatsApp (`@c.us`); contato só com `lid` fica desabilitado. `iconOnly` (lista de Contatos): abaixo de `lg` o texto sai da vista e o nome acessível vira "Conversar com <nome>", para o nome do contato não truncar no card. --}}
@php($iconOnly = $iconOnly ?? false)
@php($name = $iconOnly ? 'Conversar com '.$contact->label() : null)
@php($sizeClass = $iconOnly ? 'max-lg:w-11 max-lg:px-0!' : '')
@if (str_ends_with((string) $contact->wa_id, '@c.us'))
    <flux:button type="button" :size="$size ?? 'sm'" :variant="$variant ?? 'subtle'" icon="chat-bubble-left-right" :class="trim(($class ?? '').' '.$sizeClass)" :aria-label="$name" :title="$name" x-on:click.stop="$dispatch('start-conversation', { contactId: {{ $contact->id }} })"><span @class(['max-lg:sr-only' => $iconOnly])>{{ $text ?? 'Conversar' }}</span></flux:button>
@else
    <flux:button type="button" :size="$size ?? 'sm'" :variant="$variant ?? 'subtle'" icon="chat-bubble-left-right" :class="trim(($class ?? '').' '.$sizeClass)" :aria-label="$name" disabled data-testid="chat-disabled" title="Sem telefone: só dá para conversar com quem tem número de WhatsApp"><span @class(['max-lg:sr-only' => $iconOnly])>{{ $text ?? 'Conversar' }}</span></flux:button>
@endif
