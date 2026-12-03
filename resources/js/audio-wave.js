// Matemática pura da onda do player de áudio (sem DOM).
export const BAR_WIDTH = 3;
export const BAR_GAP = 2;
export const MIN_BAR = 0.12;
export const ENVELOPE_POINTS = 512;

const rms = (values, from, to) => {
    let sum = 0;
    for (let i = from; i < to; i++) sum += values[i] * values[i];
    return Math.sqrt(sum / (to - from));
};

// Média de volume (RMS) de cada trecho, sem normalizar.
export function envelope(samples, points = ENVELOPE_POINTS) {
    const n = Math.min(points, samples.length);
    const out = [];
    for (let i = 0; i < n; i++) {
        out.push(rms(samples, Math.floor((i * samples.length) / n), Math.floor(((i + 1) * samples.length) / n)));
    }
    return out;
}

export function barCount(width) {
    if (!(width > 0) || !Number.isFinite(width)) return 1;
    return Math.max(1, Math.floor((width + BAR_GAP) / (BAR_WIDTH + BAR_GAP)));
}

// Reagrupa o envelope em `count` barras (count >= 1, garantido por barCount), normaliza pelo maior e aplica o mínimo.
// O grupo é a RMS dos valores do envelope (RMS de RMS), de propósito.
export function bars(env, count) {
    const groups = [];
    for (let i = 0; i < count && env.length > 0; i++) {
        const from = Math.min(Math.floor((i * env.length) / count), env.length - 1);
        const to = Math.max(from + 1, Math.floor(((i + 1) * env.length) / count));
        groups.push(rms(env, from, to));
    }
    const max = Math.max(0, ...groups);
    if (max === 0) return new Array(count).fill(MIN_BAR);
    return groups.map((g) => Math.max(MIN_BAR, g / max));
}

// Versão curta do envelope (inteiros 0-99, o pico em 99): é o que se guarda no navegador e de onde saem as barras, para a
// onda guardada e a recém-decodificada desenharem igual.
export function compact(env, points = 64) {
    const out = [];
    for (let i = 0; i < points; i++) {
        const from = Math.min(Math.floor((i * env.length) / points), env.length - 1);
        const to = Math.max(from + 1, Math.floor(((i + 1) * env.length) / points));
        out.push(env.length > 0 ? rms(env, from, to) : 0);
    }
    const max = Math.max(...out);
    return out.map((v) => (max > 0 ? Math.round((v / max) * 99) : 0));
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
