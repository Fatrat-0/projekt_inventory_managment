import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createHash } from 'node:crypto';
import { estimatePassword } from '../../resources/js/components/password-strength.js';

const data = JSON.parse(readFileSync('resources/security/password-client-data.json', 'utf8'));
const source = readFileSync('resources/js/components/password-policy-client.js', 'utf8')
    .replace("import data from '../../security/password-client-data.json';", 'const data = ' + JSON.stringify(data) + ';');
const { rejectsPassword, foldPassword } = await import('data:text/javascript;base64,' + Buffer.from(source).toString('base64'));
test('all public client entries match the server digest and reject complete values only', () => {
    const hashes = data.words.map(word => createHash('sha256').update(word).digest('hex')).sort();
    assert.equal(createHash('sha256').update(hashes.join('\n') + '\n').digest('hex'), data.server_sha256);
    assert.ok(data.words.every(word => rejectsPassword(word)));
    for (const value of ['123456789012345', 'abababababababab', 'készletkezelő2026', 'ADMINISTRATOR2026!!', 'administrator١٢٣٤٥' ]) assert.equal(rejectsPassword(value), true);
    for (const value of ['a password szó egyedi hosszú jelmondatban', 'egy régi egyedi történet', 'abababababababab\n']) assert.equal(rejectsPassword(value), false);
    assert.equal(foldPassword('Straße ÁRVÍZ Σς'), 'strasse árvíz σσ');
});
test('strength uses dictionary and pattern estimates with four visible bands, never validity', () => {
    for (const [value, score] of [['passwordpassword', 0], ['coffee2026!', 2], ['abCdefghijk123', 3], ['purple silver coconut meadow', 4]]) assert.equal(estimatePassword(value).score, score);
    assert.equal(rejectsPassword('winterautumn2026'), false);
    assert.ok(estimatePassword('winterautumn2026').score <= 1);
    assert.equal(estimatePassword('egyedi szöveg '.repeat(80)).partial, true);
});
