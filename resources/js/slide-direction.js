// Direção do slide entre páginas com [wire:transition.navigate] (Primeiros passos): avançar entra da direita, o voltar do navegador entra da esquerda.
// O Livewire anima a troca; aqui só se marca a raiz (`data-slide`) para o CSS escolher o sentido. Recarregar não navega, então não marca nada.

/** `detail` é o do evento `livewire:navigate`; `history: true` é o voltar/avançar do navegador. */
export function slideDirection(detail) {
    if (! detail) return null;

    // Limite: o Livewire marca `history: true` no voltar e no avançar do navegador, então o avançar também entra pela esquerda.
    return detail.history ? 'back' : 'forward';
}

if (typeof document !== 'undefined') {
    let direction = null;
    const mark = () => { if (direction) document.documentElement.dataset.slide = direction; };

    document.addEventListener('livewire:navigate', (event) => {
        direction = slideDirection(event.detail);
        mark();
    });

    // A troca da página repõe os atributos do <html> (o voltar traz o instantâneo guardado, com o sentido antigo): marca de novo, ainda dentro da transição.
    document.addEventListener('livewire:navigated', mark);
}
