// Only fixed synthetic inputs; never accepts a password argument or emits a candidate.
import { performance } from 'node:perf_hooks';
import { readFileSync } from 'node:fs';
const start = performance.now();
const { estimatePassword } = await import('../resources/js/components/password-strength.js');
const initializationMs = performance.now() - start;
const policySource = readFileSync('resources/js/components/password-policy-client.js', 'utf8')
    .replace("import data from '../../security/password-client-data.json';", 'const data = ' + readFileSync('resources/security/password-client-data.json', 'utf8') + ';');
const { rejectsPassword } = await import('data:text/javascript;base64,' + Buffer.from(policySource).toString('base64'));
const rows = [];
for (const length of [24, 100, 1024]) {
    const value = 'minta őszinte diófa hosszú szöveg '.repeat(50).slice(0, length);
    const times = [];
    for (let run = 0; run < 20; run++) {
        const started = performance.now(); estimatePassword(value); times.push(performance.now() - started);
    }
    const policyTimes = [];
    for (let run = 0; run < 500; run++) {
        const started = performance.now(); rejectsPassword(value); policyTimes.push(performance.now() - started);
    }
    rows.push({ length, meanMs: times.reduce((a,b) => a+b, 0) / times.length, maxMs: Math.max(...times), policyMeanMs: policyTimes.reduce((a,b) => a+b, 0) / policyTimes.length, policyMaxMs: Math.max(...policyTimes) });
}
console.log(JSON.stringify({ initializationMs, samples: rows, publicClientDataBytes: readFileSync('resources/security/password-client-data.json').length }));
