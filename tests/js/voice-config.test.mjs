import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { VOICE_CONSTRAINTS, recordableMime, voiceFile } from '../../resources/js/voice-config.js';

const webm = new Uint8Array(readFileSync(new URL('./fixtures/voice-live.webm', import.meta.url)));

test('a gravação pede áudio mono: o estéreo não vira mensagem de voz', () => {
    assert.deepEqual(VOICE_CONSTRAINTS.audio.channelCount, { ideal: 1 });
});

test('voiceFile troca o WebM por OGG quando o remux funciona', async () => {
    const result = await voiceFile(new Blob([webm], { type: 'audio/webm;codecs=opus' }), 'audio/webm;codecs=opus');

    assert.equal(result.mime, 'audio/ogg');
    assert.equal(result.blob.type, 'audio/ogg');
    assert.ok(result.blob.size > 1000);
});

test('voiceFile recusa (null) o que não vira OGG/Opus mono: lixo, outros formatos e OGG que já veio pronto', async () => {
    const garbage = new Blob([new Uint8Array([1, 2, 3, 4])], { type: 'audio/webm' });

    assert.equal(await voiceFile(garbage, 'audio/webm'), null);

    for (const mime of ['audio/mp4', 'audio/ogg;codecs=opus', 'audio/ogg', '']) {
        assert.equal(await voiceFile(new Blob([webm], { type: mime }), mime), null, mime);
    }
});

test('recordableMime escolhe o primeiro formato que vira OGG e devolve null no navegador que não grava nenhum', () => {
    assert.equal(recordableMime(() => true), 'audio/webm;codecs=opus');
    assert.equal(recordableMime((type) => type === 'audio/ogg;codecs=opus'), 'audio/ogg;codecs=opus');
    assert.equal(recordableMime((type) => type === 'audio/mp4'), null);
});
