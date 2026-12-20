import assert from 'node:assert/strict';
import { execFileSync, spawnSync } from 'node:child_process';
import { mkdtempSync, mkdirSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import test from 'node:test';

const guard = resolve('.github/scripts/floor-guard.mjs');

/** Repositório temporário com dois testes: um é apagado e o outro perde uma asserção (e ganha `extra`). */
function runGuard(t, flags, extra = '') {
    const dir = mkdtempSync(join(tmpdir(), 'floor-guard-'));
    t.after(() => rmSync(dir, { recursive: true, force: true }));
    const git = (...args) => execFileSync('git', ['-c', 'user.name=t', '-c', 'user.email=t@t', '-c', 'commit.gpgsign=false', ...args], { cwd: dir });

    git('init', '-q');
    mkdirSync(join(dir, 'tests'));
    writeFileSync(join(dir, 'tests/ATest.php'), '$this->assertTrue($a);\n');
    writeFileSync(join(dir, 'tests/BTest.php'), '$this->assertTrue($b);\n$this->assertSame(1, $b);\n');
    git('add', '.');
    git('commit', '-qm', 'base');
    rmSync(join(dir, 'tests/ATest.php'));
    writeFileSync(join(dir, 'tests/BTest.php'), `$this->assertTrue($b);\n${extra}`);

    return spawnSync('node', [guard, '--base', 'HEAD', ...flags], { cwd: dir, encoding: 'utf8' });
}

test('sem o rótulo, teste apagado e asserção removida bloqueiam', (t) => {
    const { status, stderr } = runGuard(t, []);

    assert.equal(status, 1);
    assert.match(stderr, /\[test-deleted\] tests\/ATest\.php/);
    assert.match(stderr, /\[assertion-removed\] tests\/BTest\.php:2/);
});

test('o rótulo da régua não libera teste', (t) => {
    assert.equal(runGuard(t, ['--constraints-approved']).status, 1);
});

test('com testes-aprovados, os dois só avisam', (t) => {
    const { status, stdout } = runGuard(t, ['--tests-approved']);

    assert.equal(status, 0);
    assert.match(stdout, /aviso .*\[test-deleted\]/);
    assert.match(stdout, /aviso .*\[assertion-removed\]/);
});

const ruleset = (rules) => `<ruleset>${rules}</ruleset>\n`;
const method = (max) => `<rule ref="r/codesize.xml/ExcessiveMethodLength"><properties><property name="maximum" value="${max}"/></properties></rule>`;
const clean = '<rule ref="r/cleancode.xml"/>';

/** Repositório temporário em que só o `phpmd.xml` muda, de `before` para `after`; `files` são arquivos novos. */
function runPhpmdGuard(t, before, after, { flags = [], files = {} } = {}) {
    const dir = mkdtempSync(join(tmpdir(), 'floor-guard-'));
    t.after(() => rmSync(dir, { recursive: true, force: true }));
    const git = (...args) => execFileSync('git', ['-c', 'user.name=t', '-c', 'user.email=t@t', '-c', 'commit.gpgsign=false', ...args], { cwd: dir });

    git('init', '-q');
    writeFileSync(join(dir, 'phpmd.xml'), ruleset(before));
    git('add', '.');
    git('commit', '-qm', 'base');
    if (after === null) rmSync(join(dir, 'phpmd.xml'));
    else writeFileSync(join(dir, 'phpmd.xml'), ruleset(after));
    for (const [name, text] of Object.entries(files)) writeFileSync(join(dir, name), text);

    return spawnSync('node', [guard, '--base', 'HEAD', ...flags], { cwd: dir, encoding: 'utf8' });
}

for (const [name, before, after] of [
    ['regra retirada', clean + method(75), clean],
    ['regra comentada', clean + method(75), `${clean}<!-- ${method(75)} -->`],
    ['limite aumentado', method(75), method(76)],
    ['limite retirado volta ao padrão, que é maior', method(75), '<rule ref="r/codesize.xml/ExcessiveMethodLength"/>'],
    ['limite acima do padrão', '<rule ref="r/codesize.xml/ExcessiveMethodLength"/>', method(101)],
    ['regra excluída de um conjunto', clean, '<rule ref="r/cleancode.xml"><exclude name="ElseExpression"/></rule>'],
    ['exceção nova numa regra', clean, '<rule ref="r/cleancode.xml"><properties><property name="exceptions" value="x"/></properties></rule>'],
    ['regra do conjunto redefinida à parte', clean, `${clean}<rule ref="r/cleancode.xml/UndefinedVariable"><properties><property name="exceptions" value="x"/></properties></rule>`],
    ['pasta fora da análise', clean, `${clean}<exclude-pattern>app/Jobs/*</exclude-pattern>`],
    ['arquivo apagado', clean, null],
]) {
    test(`phpmd.xml afrouxado bloqueia: ${name}`, (t) => {
        const { status, stderr } = runPhpmdGuard(t, before, after);

        assert.equal(status, 1);
        assert.match(stderr, /\[phpmd-loosened\] phpmd\.xml/);
    });
}

test('baseline do PHPMD bloqueia, porque esconde avisos', (t) => {
    const { status, stderr } = runPhpmdGuard(t, clean, clean, { files: { 'phpmd.baseline.xml': '<phpmd-baseline/>\n' } });

    assert.equal(status, 1);
    assert.match(stderr, /\[phpmd-loosened\] phpmd\.baseline\.xml/);
});

test('phpmd.xml apertado passa: regra nova, limite menor e exclusão desfeita', (t) => {
    const before = '<rule ref="r/codesize.xml/ExcessiveMethodLength"/><rule ref="r/cleancode.xml"><exclude name="ElseExpression"/></rule>';
    const { status, stderr } = runPhpmdGuard(t, before, `${method(75)}${clean}<rule ref="r/design.xml/EvalExpression"/>`);

    assert.equal(status, 0, stderr);
});

test('com regua-aprovada, o phpmd.xml afrouxado só avisa', (t) => {
    const { status, stdout } = runPhpmdGuard(t, method(75), method(80), { flags: ['--constraints-approved'] });

    assert.equal(status, 0);
    assert.match(stdout, /aviso .*\[phpmd-loosened\]/);
});

test('com testes-aprovados, teste pulado continua bloqueando', (t) => {
    const { status, stderr } = runGuard(t, ['--tests-approved'], '$this->markTest' + 'Skipped();\n');

    assert.equal(status, 1);
    assert.match(stderr, /\[test-made-easier\]/);
});
