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

// O texto da conversa nova já entra na tela escondido (app.css); sem isto ela aparecia pronta, apagava e só então decodificava.
// O prazo é a rede de segurança: aconteça o que acontecer, a mensagem do cliente não fica escondida.
let deadline = 0;
let heldAt = 0;

// Da resposta até aqui já passou disto: o computador está lento, e o efeito só atrasaria mais a leitura.
const SLOW_MS = 500;

// O que entra na onda: só as linhas à vista. A biblioteca mede cada texto, e as dezenas de mensagens acima da tela atrasavam o começo.
const ROWS = '.msg-row, [data-testid="day-separator"], [data-testid="event-line"], [data-testid="note-card"]';

const releaseTalk = () => {
    clearTimeout(deadline);
    document.documentElement.removeAttribute('data-decode-hold');
};

/** A resposta de uma abertura chegou e ainda não foi para a tela: esconde o texto até `decodeTalk` assumir. */
export function holdTalk() {
    if (! library || document.hidden || still()) return;

    clearTimeout(deadline);
    document.documentElement.setAttribute('data-decode-hold', '');
    heldAt = performance.now();
    deadline = setTimeout(releaseTalk, 1000);
}

/** Decodifica as mensagens à vista. O texto segue no DOM (leitor de tela, seleção); a biblioteca só o deixa transparente sob o desenho. */
export async function decodeTalk() {
    controller?.destroy();
    controller = null;

    // Só com o texto ainda escondido: se a biblioteca chegou depois da resposta, ou o prazo venceu, ele já está à vista e apagá-lo seria pior que não animar.
    const talk = document.documentElement.hasAttribute('data-decode-hold') ? document.querySelector('[data-decode]') : null;
    if (! talk || document.hidden || performance.now() - heldAt > SLOW_MS) return releaseTalk();

    let current = null;

    try {
        const { left, top, bottom, width, height } = talk.parentElement.getBoundingClientRect();
        talk.querySelectorAll(ROWS).forEach((row) => {
            const box = row.getBoundingClientRect();
            row.toggleAttribute('data-decode-row', box.bottom > top && box.top < bottom);
        });
        // `lazy`: sem isto as mensagens fora da tela ficariam escondidas até a rolagem chegar a elas. `speed`: na velocidade padrão a conversa só ficava
        // toda legível uns 0,5 s depois de já estar na tela.
        current = library.createAsciiReveal(talk, { overlay: talk.querySelector('[data-decode-layer]'), selector: '[data-decode-row]', lazy: false, speed: 2 });
        controller = current;
        // `reveal` esconde o texto antes de devolver a promessa: soltar aqui não deixa nenhum quadro com ele à vista.
        // A onda parte do meio do que está à vista: o padrão é o meio da conversa inteira, muito acima da tela, e tudo começava no atraso máximo (220 ms de bolha vazia).
        const landed = current.reveal({ origin: { x: left + width / 2, y: top + height / 2 } });
        releaseTalk();
        await landed;
    } catch {
        releaseTalk();
        // Sem canvas (falta de memória no iPhone) a biblioteca para no meio, com o texto já transparente: a mensagem do cliente não pode sumir.
        talk.querySelectorAll('[data-ar-t], [data-ar-tc], [data-ar-m]').forEach((el) => ['data-ar-t', 'data-ar-tc', 'data-ar-m'].forEach((name) => el.removeAttribute(name)));
    } finally {
        // Se outra conversa já abriu, este foi destruído no começo dela; de novo apagaria o desenho da nova.
        if (current && controller === current) {
            current.destroy();
            controller = null;
        }
    }
}
