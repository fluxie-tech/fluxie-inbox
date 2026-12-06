// Resposta do Livewire para um componente cuja raiz já saiu do documento (troca de conversa com requisição em voo) não se aplica:
// o morph clonaria o HTML fora do escopo do Alpine e o console encheria de "Undefined variable". O 1º `updating` do morph é a raiz.

const hookMorph = () => window.Livewire.hook('morph.updating', ({ el, component, skip }) => {
    if (el === component.el && !el.isConnected) skip();
});
window.Livewire ? hookMorph() : document.addEventListener('livewire:init', hookMorph, { once: true });
