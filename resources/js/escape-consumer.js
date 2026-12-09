// Esc fecha só o que estava aberto: quem estava aberto consome a tecla (`preventDefault`), e o painel da conversa
// (resources/js/inbox-panel.js) ignora evento `defaultPrevented`. Fechado, deixa o Esc seguir para o painel.
// Quem escuta na `window` precisa fazê-lo na captura (`.window.capture`) para rodar antes do painel.
export function consumeEscape(open, event) {
    if (open !== true) {
        return false;
    }

    event.preventDefault();

    return true;
}

// Para um painel que contém outros que fecham com Esc: o Esc que alguém já consumiu, ou que vem de um `<dialog>` aberto dentro
// dele (o navegador fecha o diálogo sozinho), não é deste painel.
export function consumeOwnEscape(open, event) {
    if (event.defaultPrevented || event.target?.closest?.('dialog')) {
        return false;
    }

    return consumeEscape(open, event);
}
