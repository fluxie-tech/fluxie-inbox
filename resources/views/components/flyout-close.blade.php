{{-- X do painel lateral, escrito aqui para ser o primeiro da ordem de Tab (no Flux ele vem depois do conteúdo); mesmo desenho e o mesmo nome acessível do X padrão. Usar com `:closable="false"` no flux:modal. --}}
<div class="absolute top-0 end-0 z-10 mt-4 me-4">
    <flux:modal.close>
        <flux:button variant="ghost" icon="x-mark" size="sm" aria-label="{{ __('Close modal') }}" class="text-zinc-400! hover:text-zinc-800! dark:text-zinc-500! dark:hover:text-white!" />
    </flux:modal.close>
</div>
