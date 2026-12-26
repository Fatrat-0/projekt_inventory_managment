import { spawn } from 'node:child_process';
import { createServer } from 'node:net';
import { createRequire } from 'node:module';
import { mkdtemp, rm, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { basename, dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { setTimeout as pause } from 'node:timers/promises';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const require = createRequire(import.meta.url);
const cli = resolve(dirname(require.resolve('@playwright/test/package.json')), 'cli.js');
const port = Number(process.env.INVENTORY_BROWSER_PORT ?? 8019);
if (!Number.isInteger(port) || port < 1024 || port > 65535) {
    throw new Error('Set INVENTORY_BROWSER_PORT to a valid local port between 1024 and 65535.');
}
const address = '127.0.0.1:' + port;
const waitExit = child => new Promise((resolve, reject) => {
    child.once('error', reject);
    child.once('exit', code => resolve(code));
});
let server;
let runtime;
const manualTimeouts = process.argv.includes('--manual-timeouts');
try {
    // Refuse to reuse any pre-existing application on the test port.
    await new Promise((resolve, reject) => {
        const probe = createServer();
        probe.once('error', reject);
        probe.listen(port, '127.0.0.1', () => probe.close(resolve));
    });
    runtime = await mkdtemp(resolve(tmpdir(), 'inventory-browser-'));
    const env = { ...process.env, INVENTORY_BROWSER_RUNTIME: runtime, INVENTORY_BROWSER_PORT: String(port) };
    const prepared = await waitExit(spawn('php', ['tests/Browser/prepare.php'], { cwd: root, env, stdio: 'inherit', windowsHide: true }));
    if (prepared !== 0) throw new Error('Could not prepare the isolated browser database.');
    if (manualTimeouts) await writeFile(resolve(runtime, 'manual-session-timeouts'), 'isolated');
    let serverError;
    let log = '';
    server = spawn('php', ['-S', address, '-t', 'public', 'tests/Browser/router.php'], { cwd: root, env, stdio: ['ignore', 'ignore', 'pipe'], windowsHide: true });
    server.once('error', error => { serverError = error; });
    server.stderr.on('data', data => { log = (log + data.toString()).slice(-4000); });
    const deadline = Date.now() + 30000;
    let ready = false;
    while (Date.now() < deadline) {
        if (serverError || server.exitCode !== null) throw serverError || new Error(log);
        try {
            const response = await fetch('http://' + address + '/login', { signal: AbortSignal.timeout(1000) });
            if (response.ok) { ready = true; break; }
        } catch {}
        await pause(100);
    }
    if (!ready) throw new Error('Browser test server did not start. '+log);
    let browserExit;
    if (manualTimeouts) {
        console.log(`Elkülönített kézi próba: http://${address}/login\nTesztfiók: warehouse-admin@example.test\nTesztjelszó: browser-test-password\nCsak ebben a környezetben: 3 perc inaktivitás, 8 perc maximális élettartam. Leállítás: Ctrl+C vagy stop + Enter. A tesztadatok törlődnek.`);
        await new Promise(resolve => {
            process.once('SIGINT', resolve); process.once('SIGTERM', resolve);
            process.stdin.resume();
            process.stdin.on('data', chunk => { if (chunk.toString().trim() === 'stop') resolve(); });
        });
        process.stdin.pause();
        browserExit = 0;
    } else browserExit = await waitExit(spawn(process.execPath, [cli, 'test', ...process.argv.slice(2)], { cwd: root, env, stdio: 'inherit', windowsHide: true }));
    // A terminated child may return null; that must never report a successful test run.
    process.exitCode = Number.isInteger(browserExit) ? browserExit : 1;
} catch (error) {
    console.error(error.message);
    process.exitCode = 1;
} finally {
    if (server && server.exitCode === null) {
        const stopped = waitExit(server);
        server.kill();
        await stopped;
    }
    if (runtime) {
        const temporaryRoot = resolve(tmpdir());
        if (dirname(runtime) !== temporaryRoot || !/^inventory-browser-[A-Za-z0-9]+$/.test(basename(runtime))) {
            throw new Error('Refusing to remove a path outside the browser test directory.');
        }
        await rm(runtime, { recursive: true, force: true });
    }
}
