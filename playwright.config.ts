import { defineConfig, devices } from '@playwright/test';
import { randomBytes } from 'node:crypto';

process.env.SILVERRUN_BROWSER_PASSWORD ??= randomBytes(18).toString('hex');
process.env.SILVERRUN_BROWSER_DATABASE ??= 'silverrun_test_e2e_' + randomBytes(5).toString('hex');

export default defineConfig({
    testDir: 'tests/browser',
    workers: 1,
    fullyParallel: false,
    globalTeardown: './tests/browser/cleanup.ts',
    use: { ...devices['Desktop Chrome'], channel: 'chrome', baseURL: 'http://127.0.0.1:8181', trace: 'retain-on-failure' },
    webServer: { command: 'node tests/browser/serve.mjs', url: 'http://127.0.0.1:8181/up', timeout: 60_000 },
});
