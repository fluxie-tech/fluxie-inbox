// Dica de instalar o app (Minha conta). Puro, sem DOM (tests/js).
// 'ios': Safari do iPhone ou iPad numa aba (`navigator.standalone` só existe lá e vale `true` quando já abriu da Tela de Início): instrução, porque o Safari não instala por código.
// 'prompt': Chrome ou Edge (Android e computador) ofereceram a instalação (`beforeinstallprompt`): botão "Instalar o app".
// null: já instalado (aberto em tela cheia) ou o navegador não tem como instalar.
export function installTipMode({ iosStandalone, displayStandalone, canPrompt }) {
    if (displayStandalone || iosStandalone === true) {
        return null;
    }

    if (iosStandalone === false) {
        return 'ios';
    }

    return canPrompt ? 'prompt' : null;
}
