// Página de andamento da restauração do banco (`/restauracao`). JS puro, sem Alpine nem Livewire: a página abre com o sistema em
// manutenção e sem banco, então só consulta o JSON de estado (Redis) a cada 2 s e redesenha a etapa, a barra e o resultado.
import { view } from './restore-stage.js';

const root = document.querySelector('[data-restore-progress]');

if (root) {
    const stateUrl = document.querySelector('meta[name="restore-state-url"]')?.content;
    const doneUrl = document.querySelector('meta[name="restore-done-url"]')?.content;
    const part = (name) => root.querySelector(`[data-${name}]`);
    const [title, box, live, count, label, bar, fill, warning, idle, ok, okMessage, failed, failedMessage, back] = [
        'title', 'stage-box', 'stage-live', 'stage-count', 'stage-label', 'bar', 'bar-fill', 'warning', 'idle', 'ok', 'ok-message', 'failed', 'failed-message', 'back',
    ].map(part);
    const fills = { running: 'bg-accent', done: 'bg-ok', failed: 'bg-danger' };

    // Só grava o que mudou: a região viva (aria-live) não pode ser reescrita com o mesmo texto a cada consulta, senão o leitor repete.
    const setText = (element, text) => {
        if (element.textContent !== text) {
            element.textContent = text;
        }
    };

    const render = (state) => {
        const { heading, live: ao, bar: barra } = view(state);

        setText(title, heading);
        box.hidden = barra === null;
        live.hidden = ao === null;
        setText(count, ao?.count ?? '');
        setText(label, ao?.label ?? '');

        if (barra) {
            bar.setAttribute('aria-valuemax', barra.max);
            bar.setAttribute('aria-valuenow', barra.now);
            bar.setAttribute('aria-valuetext', barra.text);
            fill.style.width = `${barra.width}%`;
            fill.className = `h-full rounded-full transition-[width] duration-(--duration-medium) motion-reduce:transition-none ${fills[state.status] ?? fills.running}`;
        }

        if (state.status !== 'running') {
            warning?.remove(); // só enquanto roda; não volta depois
        }
        idle.hidden = state.status !== 'idle';
        ok.hidden = state.status !== 'done';
        failed.hidden = state.status !== 'failed';
        okMessage.textContent = state.status === 'done' ? state.message : '';
        failedMessage.textContent = state.status === 'failed' ? state.message : '';
        back.hidden = state.status === 'running';
    };

    const poll = async () => {
        try {
            const response = await fetch(stateUrl, { headers: { Accept: 'application/json' }, cache: 'no-store', credentials: 'same-origin' });
            const state = await response.json();
            render(state);

            if (state.status === 'done' || state.status === 'idle') {
                // Dá um instante para ler o resultado e volta para a tela de Backup (que pode pedir login de novo).
                setTimeout(() => window.location.assign(doneUrl), state.status === 'done' ? 2500 : 0);

                return;
            }

            if (state.status === 'failed') {
                return;
            }
        } catch {
            // Os containers reiniciam durante a troca: uma falha de rede aqui é esperada, tenta de novo.
        }

        setTimeout(poll, 2000);
    };

    poll();
}
