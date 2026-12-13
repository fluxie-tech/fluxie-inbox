// Contador dos números (cartões de métrica; os selos reaproveitam). Puro: quem desenha é o `write`, quem agenda é o `raf`.
// Conta só entre dois textos que são número pt-BR com o mesmo prefixo e sufixo ("1.234", "87,5%", "99+"); "—" e duração trocam direto.

const NUMBER = /^(\D*?)(\d{1,3}(?:\.\d{3})+|\d+)(?:,(\d+))?\+?(\D*)$/;

/** "87,5%" → { prefix: '', value: 87.5, decimals: 1, suffix: '%' }; o "+" do teto (99+) fica de fora; sem número, null. */
export function parseValue(text) {
    const match = NUMBER.exec(String(text));

    if (! match) {
        return null;
    }

    const decimals = (match[3] ?? '').length;

    return { prefix: match[1], value: Number(match[2].replaceAll('.', '') + (decimals ? '.' + match[3] : '')), decimals, suffix: match[4] };
}

const format = (shape, value) => shape.prefix + value.toLocaleString('pt-BR', { minimumFractionDigits: shape.decimals, maximumFractionDigits: shape.decimals }) + shape.suffix;

const easeOut = (progress) => 1 - (1 - progress) ** 3;

/**
 * `set(texto)` mostra o texto: contando a partir do que está na tela (retarget no meio da contagem parte do valor visível) ou
 * trocando seco (primeiro texto, reduced-motion, outro prefixo/sufixo, sem número). O último quadro é sempre o texto exato.
 */
export function createCounter({ write, raf, cancel, reduced, duration }) {
    let text = null;
    let shown = null;
    let handle = null;

    const show = (next, shape) => {
        write(next);
        shown = shape;
    };

    return {
        set(next) {
            if (next === text) {
                return;
            }

            text = next;

            if (handle !== null) {
                cancel(handle);
                handle = null;
            }

            const to = parseValue(next);
            const from = shown;

            if (reduced() || ! to || ! from || from.prefix !== to.prefix || from.suffix !== to.suffix) {
                show(next, to);

                return;
            }

            const shape = { ...to, decimals: Math.max(from.decimals, to.decimals) };
            const total = duration();
            let start = null;
            const step = (now) => {
                start ??= now;
                const progress = Math.min(1, (now - start) / total);

                if (progress >= 1) {
                    handle = null;
                    show(next, to);

                    return;
                }

                const value = from.value + (to.value - from.value) * easeOut(progress);

                show(format(shape, value), { ...shape, value });
                handle = raf(step);
            };

            handle = raf(step);
        },
    };
}
