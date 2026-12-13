// Cor do sistema: quem escolhe em Empresa vê na hora; os demais, na próxima navegação (o <html> vem do servidor com o `data-accent`).
// O Voltar do navegador restaura o HTML guardado ao sair da página (com a cor de então): depois do `livewire:navigated` a cor atual volta.
import { reducedMotion } from './motion.js';

const LIGHT_META = 'meta[name="theme-color"][media="(prefers-color-scheme: light)"]';

export function createAccent(doc, reduced = reducedMotion) {
    let atual = null;
    let restaurando = false;

    const ler = () => ({ palette: doc.documentElement.dataset.accent, themeColor: doc.querySelector(LIGHT_META)?.content });

    const aplicar = ({ palette, themeColor }) => {
        doc.documentElement.dataset.accent = palette;
        const claro = doc.querySelector(LIGHT_META);
        if (claro) claro.content = themeColor;
    };

    return {
        /** A cor que o servidor entregou na carga da página. */
        start() {
            atual = ler();
        },
        changed(detail) {
            atual = { palette: detail.palette, themeColor: detail.themeColor };

            // Fade curto da raiz (app.css, `accent-fade`); sem suporte ou com reduced-motion, aplica direto.
            if (typeof doc.startViewTransition !== 'function' || reduced()) {
                aplicar(atual);

                return;
            }

            const raiz = doc.documentElement;
            const nova = atual;

            raiz.classList.add('accent-fade');

            const transition = doc.startViewTransition(() => aplicar(nova));
            const fim = () => raiz.classList.remove('accent-fade');

            transition.ready.catch(() => {}); // pulada por outra transição: o DOM termina igual, só sem o fade
            transition.finished.then(fim, fim);
        },
        navigate(detail) {
            restaurando = detail?.history === true && detail?.cached === true;
        },
        navigated() {
            if (restaurando && atual) {
                aplicar(atual);
            } else {
                atual = ler();
            }
            restaurando = false;
        },
    };
}

if (typeof window !== 'undefined') {
    const accent = createAccent(document);
    accent.start();
    window.addEventListener('accent-changed', (event) => accent.changed(event.detail));
    document.addEventListener('livewire:navigate', (event) => accent.navigate(event.detail));
    document.addEventListener('livewire:navigated', () => accent.navigated());
}
