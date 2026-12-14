#!/usr/bin/env node
// Roda só os testes ligados ao que mudou desde origin/main (codegraph affected, profundidade 1), para o fim da tarefa caber em ~90 s.
// A suíte inteira roda no CI. Sai 2 quando não consegue decidir (sem merge base, codegraph falhou): nunca passa calado.
import { execFileSync, spawnSync } from 'node:child_process';
import { existsSync } from 'node:fs';

const git = (args) => execFileSync('git', args, { encoding: 'utf8' });
const bail = (msg) => { console.error('affected-tests: ' + msg); process.exit(2); };

let base;
try { base = git(['merge-base', 'origin/main', 'HEAD']).trim(); } catch { bail('sem merge base contra origin/main'); }

const changed = [...git(['diff', '--name-only', base]).split('\n'), ...git(['ls-files', '--others', '--exclude-standard']).split('\n')]
  .map((f) => f.trim()).filter((f) => f.endsWith('.php') && existsSync(f));
if (changed.length === 0) { console.log('affected-tests: nenhum PHP mudou'); process.exit(0); }

const cg = spawnSync('codegraph', ['affected', '-q', '-d', '1', '--stdin'], { input: changed.join('\n'), encoding: 'utf8', shell: true });
if (cg.status !== 0) bail('codegraph affected falhou');

const tests = [...new Set([
  ...cg.stdout.split('\n').map((s) => s.trim()).filter((s) => s.startsWith('tests/')),
  ...changed.filter((f) => /^tests\/.*Test\.php$/.test(f)),
])].filter((f) => existsSync(f));
if (tests.length === 0) { console.log('affected-tests: nenhum teste ligado ao que mudou'); process.exit(0); }

console.log('affected-tests: ' + tests.length + ' arquivo(s) de teste');
const run = spawnSync('php', ['vendor/bin/phpunit', ...tests], { stdio: 'inherit' });
process.exit(run.status ?? 2);
