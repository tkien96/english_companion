import { spawn, spawnSync } from 'node:child_process';
import { once } from 'node:events';
import { randomBytes } from 'node:crypto';
import { mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { setTimeout } from 'node:timers/promises';

export default async function setup(config) {
    const url = new URL(config.projects[0].use.baseURL);
    const directory = mkdtempSync(join(tmpdir(), 'companion-browser-'));
    const database = join(directory, 'test.sqlite');
    writeFileSync(database, '');
    const env = {
        ...process.env, APP_ENV: 'testing', APP_URL: url.origin,
        APP_KEY: 'base64:' + randomBytes(32).toString('base64'),
        DB_CONNECTION: 'sqlite', DB_DATABASE: database, DB_URL: '',
        SESSION_DRIVER: 'database', CACHE_STORE: 'array', COMPANION_TEST_STORAGE: directory,
    };
    const php = process.env.COMPANION_PHP || 'php';
    let server, exited;
    async function cleanup() {
        if (server) {
            server.kill();
            await exited;
        }
        rmSync(directory, { recursive: true, force: true });
    }

    try {
        for (const args of [['artisan', 'migrate', '--seed', '--force'], ['tests/browser/create-editor.php']]) {
            const result = spawnSync(php, args, { env, stdio: 'inherit' });
            if (result.status !== 0) throw result.error ?? new Error('Test bootstrap failed: ' + args.join(' '));
        }
        const router = join(process.cwd(), 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php');
        server = spawn(php, ['-S', url.host, router], { cwd: 'public', env, stdio: 'ignore' });
        exited = once(server, 'exit').catch(() => null);
        for (let attempt = 0; attempt < 40; attempt++) {
            if (server.exitCode !== null) throw new Error('The isolated test server exited.');
            const response = await fetch(new URL('/login', url), { signal: AbortSignal.timeout(1000) }).catch(() => null);
            if (response?.ok) return cleanup;
            await setTimeout(250);
        }
        throw new Error('The isolated test server did not become ready.');
    } catch (error) {
        await cleanup();
        throw error;
    }
}
