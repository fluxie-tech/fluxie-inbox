// npm audit pelo lockfile, reprovando em aviso alto ou crítico (o mesmo que --audit-level=high), menos os GHSAs de
// ALLOWED. O npm audit não tem como ignorar um aviso, por isso este filtro. Confere o lockfile da raiz e o do site/.
// Uso: node .github/scripts/npm-audit.mjs
import { execFileSync } from 'node:child_process';
import { resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

// Cada entrada: motivo e a data em que foi conferida. Tirar assim que houver versão corrigida e o Dependabot subir.
// O GHSA-fc5q-39xc-vjpf (picomatch) saiu daqui em 24/11/2026: o GitHub retirou o aviso em 18/11/2026.
const ALLOWED = [];

const LOCKFILE_DIRS = ['.', 'site'];
// Raiz do repositório a partir deste arquivo (.github/scripts/), para não depender de onde o comando roda.
const REPO_ROOT = fileURLToPath(new URL('../..', import.meta.url));
const BLOCKING = new Set(['high', 'critical']);

export function blockingAdvisories(report, allowed) {
    if (!report || typeof report.vulnerabilities !== 'object' || report.vulnerabilities === null) {
        throw new Error(`relatório do npm audit sem "vulnerabilities": ${JSON.stringify(report).slice(0, 300)}`);
    }
    const found = new Map();
    for (const vuln of Object.values(report.vulnerabilities)) {
        for (const via of vuln.via ?? []) {
            if (typeof via !== 'object' || !BLOCKING.has(via.severity)) {
                continue;
            }
            const ghsa = String(via.url ?? '').split('/').pop();
            if (!allowed.includes(ghsa) && !found.has(ghsa)) {
                found.set(ghsa, { ghsa, name: via.name, severity: via.severity, title: via.title });
            }
        }
    }
    return [...found.values()];
}

function audit(cwd) {
    try {
        return execFileSync('npm', ['audit', '--package-lock-only', '--json'], { encoding: 'utf8', cwd, shell: process.platform === 'win32' });
    } catch (error) {
        // npm audit sai com 1 quando acha qualquer aviso; o JSON continua na saída e é ele que decide.
        if (typeof error.stdout === 'string' && error.stdout.trim() !== '') {
            return error.stdout;
        }
        throw error;
    }
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
    const blocking = LOCKFILE_DIRS.flatMap((dir) => blockingAdvisories(JSON.parse(audit(resolve(REPO_ROOT, dir))), ALLOWED).map((a) => ({ ...a, dir })));
    for (const a of blocking) {
        console.error(`${a.dir}: ${a.severity}: ${a.name} ${a.ghsa} ${a.title}`);
    }
    console.log(blocking.length === 0
        ? `npm audit: nenhum aviso alto ou crítico (liberados: ${ALLOWED.join(', ') || 'nenhum'})`
        : `npm audit: ${blocking.length} aviso(s) alto(s) ou crítico(s)`);
    process.exit(blocking.length === 0 ? 0 : 1);
}
