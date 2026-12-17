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

test('com testes-aprovados, teste pulado continua bloqueando', (t) => {
    const { status, stderr } = runGuard(t, ['--tests-approved'], '$this->markTest' + 'Skipped();\n');

    assert.equal(status, 1);
    assert.match(stderr, /\[test-made-easier\]/);
});
