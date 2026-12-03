// Matemática pura da onda do player de áudio (sem DOM).
export const BAR_WIDTH = 2;
export const BAR_GAP = 1.4;
export const MIN_BAR = 0.12;
export const WAVE_POINTS = 64;

// Método do WhatsApp: média do valor absoluto de cada bloco, normalizada pelo maior e levada a inteiros de 0 a 100.
export function waveform(samples, points = WAVE_POINTS) {
    const means = [];
    for (let i = 0; i < points; i++) {
        const from = Math.floor((i * samples.length) / points);
        const to = Math.floor(((i + 1) * samples.length) / points);
        let sum = 0;
        for (let j = from; j < to; j++) sum += Math.abs(samples[j]);
        means.push(to > from ? sum / (to - from) : 0);
    }
    const max = Math.max(...means);
    return means.map((m) => (max > 0 ? Math.round((m / max) * 100) : 0));
}

export function barCount(width) {
    if (!(width > 0) || !Number.isFinite(width)) return 1;
    return Math.max(1, Math.floor((width + BAR_GAP) / (BAR_WIDTH + BAR_GAP)));
}

// Reagrupa a onda (0 a 100) em `count` barras pela média, sem renormalizar, e aplica o mínimo.
export function bars(wave, count) {
    const out = [];
    for (let i = 0; i < count; i++) {
        if (wave.length === 0) {
            out.push(MIN_BAR);
            continue;
        }
        const from = Math.min(Math.floor((i * wave.length) / count), wave.length - 1);
        const to = Math.max(from + 1, Math.floor(((i + 1) * wave.length) / count));
        let sum = 0;
        for (let j = from; j < to; j++) sum += wave[j];
        out.push(Math.max(MIN_BAR, sum / (to - from) / 100));
    }
    return out;
}

// Barras de espera, antes de haver onda: todas na mesma altura baixa.
export function idleBars(count) {
    return new Array(count).fill(0.3);
}

// Quanto da barra `index` já foi tocado, de 0 a 1.
export function fill(index, count, progress) {
    const p = Number.isFinite(progress) ? Math.min(1, Math.max(0, progress)) : 0;
    return Math.min(1, Math.max(0, p * count - index));
}
