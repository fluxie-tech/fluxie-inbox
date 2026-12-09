// Depois de um wire:navigate o link clicado some e o foco cai no <body>: leva-o ao conteúdo (o "pular para o conteúdo" faz o mesmo).
// O primeiro `livewire:navigated` é a carga da página, não uma navegação; e página que já pôs o foco num campo (composer) fica como está.

export function focusContent(doc) {
    const main = doc.getElementById('conteudo');

    if (main && (!doc.activeElement || doc.activeElement === doc.body)) {
        main.focus({ preventScroll: true });
    }
}

if (typeof document !== 'undefined') {
    let first = true;

    document.addEventListener('livewire:navigated', () => {
        if (first) {
            first = false;

            return;
        }

        focusContent(document);
    });
}
