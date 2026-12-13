// Movimento: o que os scripts precisam saber do CSS (reduced-motion e os tokens de duração), num lugar só.

export const reducedMotion = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches === true;

/** "320ms" ou "0.32s" em milissegundos; o que não for tempo cai no padrão. */
export function tokenMs(raw, fallback) {
    const match = /^\s*([\d.]+)(ms|s)\s*$/.exec(String(raw));

    return match ? Number(match[1]) * (match[2] === 's' ? 1000 : 1) : fallback;
}

/** `--duration-fast` (200 ms) e `--ease-out` do app.css, para animações feitas em JS. */
export const fastMotion = () => {
    const style = getComputedStyle(document.documentElement);

    return { duration: tokenMs(style.getPropertyValue('--duration-fast'), 200), easing: style.getPropertyValue('--ease-out').trim() || 'ease-out' };
};

/** `--duration-medium` (320 ms) do app.css. */
export const durationMedium = () => tokenMs(getComputedStyle(document.documentElement).getPropertyValue('--duration-medium'), 320);
