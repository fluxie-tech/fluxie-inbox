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
