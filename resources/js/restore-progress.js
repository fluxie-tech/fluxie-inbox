// Página de andamento da restauração do banco (`/restauracao`). JS puro, sem Alpine nem Livewire: a página abre com o sistema em
// manutenção e sem banco, então só consulta o JSON de estado (Redis) a cada 2 s e redesenha a etapa, a barra e o resultado.
import { stage } from './restore-stage.js';

const root = document.querySelector('[data-restore-progress]');

if (root) {
    const stateUrl = document.querySelector('meta[name="restore-state-url"]')?.content;
    const doneUrl = document.querySelector('meta[name="restore-done-url"]')?.content;
    const part = (name) => root.querySelector(`[data-${name}]`);
    const [title, box, count, label, bar, fill, warning, idle, ok, okMessage, failed, failedMessage, back] = [
        'title', 'stage-box', 'stage-count', 'stage-label', 'bar', 'bar-fill', 'warning', 'idle', 'ok', 'ok-message', 'failed', 'failed-message', 'back',
    ].map(part);
    const fills = { running: 'bg-accent', done: 'bg-ok', failed: 'bg-danger' };

    const render = (state) => {
        const etapa = stage(state);

        title.textContent = state.status === 'idle' ? 'Restauração do banco' : state.title;
        box.hidden = etapa === null;

        if (etapa) {
            count.textContent = `Etapa · ${etapa.current} de ${etapa.total}`;
            label.textContent = etapa.label;
            bar.setAttribute('aria-valuemax', etapa.total);
            bar.setAttribute('aria-valuenow', state.status === 'done' ? etapa.total : etapa.done);
            bar.setAttribute('aria-valuetext', `Etapa ${etapa.current} de ${etapa.total}: ${etapa.label}`);
            fill.style.width = `${((state.status === 'done' ? etapa.total : etapa.done) / etapa.total) * 100}%`;
            fill.className = `h-full rounded-full transition-[width] duration-300 motion-reduce:transition-none ${fills[state.status] ?? fills.running}`;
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
