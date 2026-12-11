<div class="flex">
    @if ($item !== null)
        {{-- Só o vermelho de estourados (decisão 3); o nome começa pelo texto visível, "Fila" e o número (WCAG 2.5.3). --}}
        <x-bottom-bar.item :href="route($item->route)" :icon="$item->icon" :label="$item->label" :current="$current" :badge="$counts['breached']"
            :name="$counts['breached'] > 0 ? $item->label.' '.$counts['breached'].': '.$counts['breached'].' com SLA estourado' : null" />
    @endif
</div>
