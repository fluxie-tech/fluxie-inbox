// Depois de um wire:navigate o link clicado some e o foco cai no <body>: leva-o ao conteúdo (o "pular para o conteúdo" faz o mesmo).
// Sem #conteudo (as telas de Acesso, como os Primeiros passos), o foco vai ao título da página (`data-page-title`): quem usa leitor ouve o passo novo.
// O primeiro `livewire:navigated` é a carga da página, não uma navegação; e página que já pôs o foco num campo (composer) fica como está.

export function focusContent(doc) {
    const target = doc.getElementById('conteudo') ?? doc.querySelector('[data-page-title]');

    if (target && (!doc.activeElement || doc.activeElement === doc.body)) {
        target.focus({ preventScroll: true });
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
