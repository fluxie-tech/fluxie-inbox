import assert from 'node:assert/strict';
import { test } from 'node:test';

import { restoreFresh } from '../../resources/js/history-fresh.js';

// Voltar/Avançar do navegador não pode reabrir a Automação (lista ou editor) com o HTML guardado do wire:navigate: o grafo e o status mudam no editor.
const navegacao = (url, { history = true, cached = true } = {}) => {
    const state = { prevented: false, reloaded: 0 };
    const event = { detail: { url: new URL(url, 'http://localhost'), history, cached }, preventDefault: () => (state.prevented = true) };

    restoreFresh(event, () => state.reloaded++);

    return state;
};

for (const [nome, url, opcoes, recarrega] of [
    ['Voltar ao editor', '/automacao/3', {}, true],
    ['Voltar à lista', '/automacao', {}, true],
    ['Voltar à lista com barra final', '/automacao/', {}, true],
    ['Voltar à Fila', '/inbox', {}, false],
    ['link normal ao editor (busca nova)', '/automacao/3', { history: false, cached: false }, false],
    ['Voltar sem cópia guardada (o Livewire já busca)', '/automacao/3', { cached: false }, false],
]) {
    test(`${nome}: ${recarrega ? 'recarrega do servidor' : 'segue com o Livewire'}`, () => {
        const { prevented, reloaded } = navegacao(url, opcoes);

        assert.equal(prevented, recarrega);
        assert.equal(reloaded, recarrega ? 1 : 0);
    });
}
