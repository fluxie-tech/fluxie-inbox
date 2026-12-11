// A etapa do andamento da restauração (ou do zerar): a em andamento, a que falhou, a seguinte à última feita, ou a última ao concluir.
// Mesma regra de RestoreProgress::stage() (a página abre desenhada pelo servidor e o JS redesenha a cada 2 s).
export function stage({ status, steps }) {
    const total = steps.length;

    if (total === 0) {
        return null;
    }

    const done = steps.filter((step) => step.state === 'done').length;
    const active = steps.findIndex((step) => step.state === 'running' || step.state === 'failed');
    const current = status === 'done' ? total : active >= 0 ? active + 1 : Math.min(done + 1, total);

    return { current, total, done, label: steps[current - 1].label };
}
