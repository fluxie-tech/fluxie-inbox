// A conversa aberta por um card chega "decodificando" (ascii-reveal): o texto entra por uma grade de caracteres enquanto o esqueleto esmaece.
// Quem decide a hora é o store `openTicket` (open-ticket.js): `prepareDecode` no clique, `decodeTalk` quando o servidor confirma a abertura.

import { reducedMotion } from './motion.js';

let library = null;
let controller = null;

// Em `forced-colors` o navegador pinta o texto por cima do desenho: a conversa aparece direto, como em reduced-motion.
const still = () => reducedMotion() || window.matchMedia?.('(forced-colors: active)').matches === true;

/** Baixa a biblioteca enquanto o servidor responde. Se ela não chegar a tempo, ou falhar, a conversa aparece sem o efeito. */
export async function prepareDecode() {
    if (library || still()) return;

    try {
        library = await import('ascii-reveal/core');
    } catch {
        library = null;
    }
}

/** Decodifica as mensagens à vista. O texto segue no DOM (leitor de tela, seleção); a biblioteca só o deixa transparente sob o desenho. */
export async function decodeTalk() {
    controller?.destroy();
    controller = null;

    if (! library || document.hidden || still()) return;

    const talk = document.querySelector('[data-decode]');
    if (! talk) return;

    // `lazy`: sem isto as mensagens fora da tela ficariam escondidas até a rolagem chegar a elas.
    const current = library.createAsciiReveal(talk, { overlay: talk.querySelector('[data-decode-layer]'), lazy: false });
    controller = current;

    try {
        await current.reveal();
    } catch {
        // Sem canvas (falta de memória no iPhone) a biblioteca para no meio, com o texto já transparente: a mensagem do cliente não pode sumir.
        talk.querySelectorAll('[data-ar-t], [data-ar-tc], [data-ar-m]').forEach((el) => ['data-ar-t', 'data-ar-tc', 'data-ar-m'].forEach((name) => el.removeAttribute(name)));
    } finally {
        // Se outra conversa já abriu, este foi destruído no começo dela; de novo apagaria o desenho da nova.
        if (controller === current) {
            current.destroy();
            controller = null;
        }
    }
}
