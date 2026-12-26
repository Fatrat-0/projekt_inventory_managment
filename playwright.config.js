import { defineConfig } from '@playwright/test';

const engine = process.env.INVENTORY_BROWSER_ENGINE ?? 'chromium';
if (!['chromium', 'firefox', 'webkit'].includes(engine)) throw new Error('Unsupported browser engine.');

export default defineConfig({
    testDir: './tests/Browser',
    testMatch: '**/*.spec.js',
    workers: 1,
    fullyParallel: false,
    reporter: 'list',
    use: { baseURL: 'http://127.0.0.1:' + Number(process.env.INVENTORY_BROWSER_PORT ?? 8019), browserName: engine, ...(engine === 'chromium' ? { channel: 'chrome' } : {}), headless: true, trace: 'retain-on-failure' },
});
