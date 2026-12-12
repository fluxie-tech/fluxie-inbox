{{-- Abaixo de lg a Automação não abre (decisão 30): no lugar do conteúdo, a mensagem e o caminho de volta. O conteúdo fica escondido por CSS. --}}
<div class="lg:hidden">
    <x-empty-state title="A Automação abre só no computador" description="Abra esta página num computador ou num tablet deitado para criar e editar as automações.">
        <x-slot:action>
            <flux:button size="sm" variant="primary" :href="route('inbox')">Ir para a Fila</flux:button>
        </x-slot:action>
    </x-empty-state>
</div>
