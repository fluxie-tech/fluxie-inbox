<div class="flex">
    @if ($item !== null)
        {{-- O número de atrasadas, o mesmo do menu lateral; o nome começa pelo texto visível, "Fila" e o número (WCAG 2.5.3). --}}
        <x-bottom-bar.item :href="route($item->route)" :icon="$item->icon" :label="$item->label" :current="$current" :badge="$badge"
            :name="$badge > 0 ? $item->label.' '.$badge.($badge === 1 ? ' atrasada' : ' atrasadas') : null" />
    @endif
</div>
