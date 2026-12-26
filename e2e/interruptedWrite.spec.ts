import { expect, test, type Page } from '@playwright/test';
import { mkdtemp, readFile, rm, writeFile } from 'node:fs/promises';
import { createServer, type Server } from 'node:http';
import type { AddressInfo } from 'node:net';
import { tmpdir } from 'node:os';
import { basename, join, resolve } from 'node:path';
import { build } from 'vite';
import { sqliteHotJournal } from '../vite/sqliteHotJournal';

// The installed Evolu driver and SQLite, bundled and run in a real browser, without the application or an account.
// The database is not encrypted, as in resources/js/evolu/client.ts. Keep it so with this SQLite version: its
// encryption breaks the journal of a large transaction, and then even an ordinary rollback damages the database.
const WORKER = `
import { createWasmSqliteDriver } from ${JSON.stringify(resolve('node_modules/@evolu/web/dist/src/WasmSqliteDriver.js'))};
self.onmessage = async ({ data }) => {
    try {
        const db = await createWasmSqliteDriver('interrupted');
        const run = (sql) => db.exec({ sql, parameters: [] }, false).rows;
        const insert = (from, to) => run('with recursive n(x) as (select ' + from + ' union all select x + 1 from n where x < '
            + to + ") insert into t select x, 'saved', randomblob(900) from n");
        if (data === 'interrupt') {
            run('create table t(id integer primary key, state text, body blob)');
            insert(1, 200);
            // A small cache makes the open transaction reach the database file, as a large sync does.
            run('pragma cache_size = 20');
            run('begin');
            run("update t set state = 'unsaved', body = randomblob(1200)");
            insert(201, 300);
            return self.postMessage('writing');
        }
        self.postMessage({
            integrity: run('pragma integrity_check').map((row) => row.integrity_check),
            rows: run('select state, count(*) as count from t group by state'),
        });
    } catch (error) {
        self.postMessage({ error: error?.name + ': ' + error?.message });
    }
};`;
const RECOVERED = { integrity: ['ok'], rows: [{ state: 'saved', count: 200 }] };

/** Runs one step in a new worker, then ends the worker as leaving the page does. */
const step = (page: Page, name: 'interrupt' | 'reopen') => page.evaluate(async (name) => {
    const worker = new Worker('/worker.js', { type: 'module' });
    try {
        return await new Promise<unknown>((done, fail) => {
            worker.onmessage = ({ data }) => done(data);
            worker.onerror = ({ message }) => fail(new Error(`The worker did not start: ${message}`));
            worker.postMessage(name);
        });
    } finally {
        worker.terminate();
    }
}, name);

/** The browser releases the files of an ended worker a moment later. */
const reopen = async (page: Page) => {
    let result: unknown;
    await expect.poll(async () => JSON.stringify(result = await step(page, 'reopen')))
        .not.toContain('NoModificationAllowedError');
    return result;
};

test.describe('interrupted write of the local database', () => {
    test.use({ storageState: { cookies: [], origins: [] } });

    let directory: string;
    let server: Server | undefined;

    const open = async (page: Page, plugins: ReturnType<typeof sqliteHotJournal>[]) => {
        await build({
            configFile: false, envDir: false, publicDir: false, logLevel: 'error', root: directory, plugins,
            worker: { format: 'es' },
            build: {
                outDir: 'out', target: 'esnext', minify: false,
                rollupOptions: { input: join(directory, 'worker.js'), output: { entryFileNames: 'worker.js' } },
            },
        });
        server = createServer(async (request, response) => {
            const name = basename(request.url!.split('?')[0]!);
            if (!name) return response.setHeader('Content-Type', 'text/html').end('<!doctype html><title>SQLite</title>');
            const file = await readFile(join(directory, 'out', name))
                .catch(() => readFile(join(directory, 'out/assets', name))).catch(() => null);
            response.statusCode = file ? 200 : 404;
            response.setHeader('Content-Type', name.endsWith('.wasm') ? 'application/wasm' : 'text/javascript').end(file);
        });
        await new Promise<void>((done) => server!.listen(0, '127.0.0.1', done));
        await page.goto(`http://127.0.0.1:${(server.address() as AddressInfo).port}/`);
    };

    test.beforeEach(async () => {
        directory = await mkdtemp(join(tmpdir(), 'satflux-sqlite-'));
        await writeFile(join(directory, 'worker.js'), WORKER);
    });
    test.afterEach(async () => {
        server?.closeAllConnections();
        server?.close();
        await rm(directory, { recursive: true, force: true });
    });

    test('is rolled back to the last saved state when the database is opened again', async ({ page }) => {
        await open(page, [sqliteHotJournal()]);
        expect(await step(page, 'interrupt')).toBe('writing');
        expect(await reopen(page)).toEqual(RECOVERED);
    });

    // When this fails, the library recovers by itself: remove the plugin and this file.
    test('still needs the build plugin', async ({ page }) => {
        await open(page, []);
        expect(await step(page, 'interrupt')).toBe('writing');
        // The unfinished transaction stays in the file and breaks it. An error of the worker is not this result.
        expect(await reopen(page)).toEqual({
            integrity: [expect.stringContaining('*** in database main ***')],
            rows: expect.arrayContaining([{ state: 'unsaved', count: expect.any(Number) }]),
        });
    });
});
