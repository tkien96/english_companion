import { defineConfig } from '@playwright/test';

export default defineConfig({
    testDir: './tests/browser',
    workers: 1,
    globalSetup: './tests/browser/server.mjs',
    use: {
        baseURL: 'http://127.0.0.1:' + (process.env.COMPANION_TEST_PORT || '28765'),
        channel: process.env.COMPANION_BROWSER_CHANNEL || 'chrome',
    },
});
