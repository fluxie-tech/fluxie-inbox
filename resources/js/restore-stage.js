// A etapa do andamento da restauração (ou do zerar): a em andamento, a que falhou, a seguinte à última feita, ou a última ao concluir.
// Mesma regra de RestoreProgress::stage() (a página abre desenhada pelo servidor e o JS redesenha a cada 2 s).
// Falha antes de qualquer etapa (nada feito, nada em andamento) não tem etapa: a barra e o "Etapa" não aparecem.
export function stage({ status, steps }) {
    const total = steps.length;

    if (total === 0) {
        return null;
    }

    const done = steps.filter((step) => step.state === 'done').length;
    const active = steps.findIndex((step) => step.state === 'running' || step.state === 'failed');

    if (status === 'failed' && active < 0 && done === 0) {
        return null;
    }

    const current = status === 'done' ? total : active >= 0 ? active + 1 : Math.min(done + 1, total);

    return { current, total, done, label: steps[current - 1].label };
}

// O que a página mostra: o título (o gerúndio do andamento some ao concluir), a região viva ("Etapa · N de M" + nome; só enquanto não concluiu) e a barra. O número lido pelo
// leitor de tela (valuenow) é o das etapas feitas, o mesmo da largura da barra; o texto lido diz a etapa de agora.
export function view(state) {
    const etapa = stage(state);
    const done = state.status === 'done';
    const heading = state.status === 'running' || state.status === 'failed' ? state.title : state.kind === 'reset' ? 'Zerar o sistema' : 'Restauração do banco';

    if (etapa === null) {
        return { heading, live: null, bar: null };
    }

    const feitas = done ? etapa.total : etapa.done;
    const text = done ? 'Concluído' : `${feitas} de ${etapa.total} etapas feitas. ${state.status === 'failed' ? 'Falhou em' : 'Agora'}: ${etapa.label}`;

    return {
        heading,
        live: done ? null : { count: `Etapa · ${etapa.current} de ${etapa.total}`, label: etapa.label },
        bar: { now: feitas, max: etapa.total, text, width: (feitas / etapa.total) * 100 },
    };
}
