// Esc dentro do campo de busca da Fila (resources/js/queue-search.js): com termo, limpa e consome a tecla; vazio, deixa o Esc seguir para o resto da tela.
import { consumeEscape } from './escape-consumer.js';

export function clearsOnEscape(value, event) {
    return consumeEscape(value.trim() !== '', event);
}
