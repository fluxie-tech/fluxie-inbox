// `wire:navigate.hover` pré-carrega a página ao passar o mouse, mas o Livewire também o dispara no foco: o Tab pelo menu faria um GET
// (e uma renderização inteira da página) por item. Aqui o foco nesses links não chega ao ouvinte dele; o mouse segue pré-carregando.
// shortcut: depende de o Livewire ouvir `focus` no próprio link; rever ao subir o Livewire (livewire.esm.js, whenThisLinkIsHoveredOrFocusedFor).
document.addEventListener('focus', (event) => {
    if (event.target.matches?.('[wire\\:navigate\\.hover]')) event.stopImmediatePropagation();
}, true);
